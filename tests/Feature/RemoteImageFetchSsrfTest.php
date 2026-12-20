<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RemoteFetch\BoundedResponseReader;
use App\Services\RemoteFetch\DnsResolverInterface;
use App\Services\RemoteFetch\IpAddressPolicy;
use App\Services\RemoteFetch\RemoteImageInspector;
use App\Services\RemoteFetch\RemoteImageUrlValidator;
use App\Services\RemoteFetch\SafeRemoteImageFetcher;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RemoteImageFetchSsrfTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocks_private_and_mapped_ipv6_and_non_http_targets(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $urls = [
            'http://127.0.0.1/',
            'http://169.254.169.254/latest/meta-data/',
            'http://100.64.0.1/',
            'http://[::1]/',
            'http://[::ffff:127.0.0.1]/',
            'ftp://example.com/image.png',
            'gopher://example.com/',
        ];

        foreach ($urls as $url) {
            $this->getJson('/api/fetch-image?url='.urlencode($url))->assertStatus(400);
        }
    }

    public function test_blocks_hostname_resolving_to_private_ip(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $this->bindFetcherWithDns(['a' => ['10.0.0.5'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false], [
            new Response(200, ['Content-Type' => 'image/png'], $this->pngBytes()),
        ]);

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertStatus(400);
    }

    public function test_blocks_mixed_public_private_dns_answers(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $this->bindFetcherWithDns(['a' => ['93.184.216.34'], 'aaaa' => ['::1'], 'a_error' => false, 'aaaa_error' => false], [
            new Response(200, ['Content-Type' => 'image/png'], $this->pngBytes()),
        ]);

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertStatus(400);
    }

    public function test_redirect_to_private_target_is_blocked_before_followup_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $requests = 0;
        $this->bindFetcherWithDns(
            ['a' => ['93.184.216.34'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false],
            [new Response(302, ['Location' => 'http://127.0.0.1/internal'])],
            $requests,
            function (string $host): array {
                if ($host === '127.0.0.1') {
                    return ['a' => ['127.0.0.1'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false];
                }

                return ['a' => ['93.184.216.34'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false];
            }
        );

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertStatus(400);

        $this->assertSame(1, $requests);
    }

    public function test_oversized_content_length_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $big = str_repeat('A', 1024);
        $this->bindFetcherWithDns(['a' => ['93.184.216.34'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false], [
            new Response(200, ['Content-Type' => 'image/png', 'Content-Length' => '99999999'], $big),
        ]);
        config(['services.remote_image.max_bytes' => 2048]);

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertStatus(400);
    }

    public function test_missing_content_length_is_allowed_when_body_is_valid_and_bounded(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $png = $this->pngBytes();
        $this->bindFetcherWithDns(['a' => ['93.184.216.34'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false], [
            new Response(200, ['Content-Type' => 'image/png'], $png),
        ]);

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_rejects_unexpected_content_encoding(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $this->bindFetcherWithDns(['a' => ['93.184.216.34'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false], [
            new Response(200, ['Content-Type' => 'image/png', 'Content-Encoding' => 'gzip'], $this->pngBytes()),
        ]);

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertStatus(400);
    }

    public function test_rejects_non_image_content(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');
        $this->bindFetcherWithDns(['a' => ['93.184.216.34'], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false], [
            new Response(200, ['Content-Type' => 'text/html'], '<html>not image</html>'),
        ]);

        $this->getJson('/api/fetch-image?url='.urlencode('https://example.com/photo.png'))
            ->assertStatus(400);
    }

    private function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    }

    /** @param array{a:list<string>,aaaa:list<string>,a_error:bool,aaaa_error:bool} $dns */
    private function bindFetcherWithDns(array $dns, array $responses, ?int &$requests = null, ?callable $dnsCallback = null): void
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::tap(function () use (&$requests) {
            if (is_int($requests)) {
                $requests++;
            }
        }));
        $resolver = new class($dns, $dnsCallback) implements DnsResolverInterface
        {
            public function __construct(private array $dns, private $cb) {}

            public function resolve(string $host): array
            {
                if (is_callable($this->cb)) {
                    return ($this->cb)($host);
                }

                return $this->dns;
            }
        };

        $this->app->instance(SafeRemoteImageFetcher::class, new SafeRemoteImageFetcher(
            $resolver,
            new IpAddressPolicy,
            new RemoteImageUrlValidator,
            new BoundedResponseReader,
            new RemoteImageInspector,
            fn (array $options) => new Client(array_merge($options, ['handler' => $stack])),
        ));
    }
}
