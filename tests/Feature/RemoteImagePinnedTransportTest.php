<?php

namespace Tests\Feature;

use App\Services\RemoteFetch\BoundedResponseReader;
use App\Services\RemoteFetch\DnsResolverInterface;
use App\Services\RemoteFetch\IpAddressPolicy;
use App\Services\RemoteFetch\RemoteFetchException;
use App\Services\RemoteFetch\RemoteImageInspector;
use App\Services\RemoteFetch\RemoteImageUrlValidator;
use App\Services\RemoteFetch\SafeRemoteImageFetcher;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('network-local')]
class RemoteImagePinnedTransportTest extends TestCase
{
    private string $tmpDir;

    /** @var resource|null */
    private $serverProc = null;

    /** @var array<int, resource> */
    private $pipes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lookforge-pin-'.bin2hex(random_bytes(4));
        if (! mkdir($this->tmpDir, 0777, true) && ! is_dir($this->tmpDir)) {
            $this->fail('Could not create temp dir for fixture server.');
        }
    }

    protected function tearDown(): void
    {
        $this->stopServer();
        if (isset($this->tmpDir) && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_real_curl_transport_connects_to_resolver_pinned_ip_and_preserves_host(): void
    {
        if (! extension_loaded('curl')) {
            $this->markTestSkipped('curl extension not available');
        }

        $png = $this->pngBytes();
        $logFile = $this->tmpDir.DIRECTORY_SEPARATOR.'requests.jsonl';
        file_put_contents($this->tmpDir.DIRECTORY_SEPARATOR.'img.png', $png);
        $this->writeRouter($this->tmpDir);

        $port = $this->findFreePort();
        $host = 'lookforge-pin-test.invalid';
        config(['services.remote_image.allowed_ports' => [80, 443, $port]]);
        $this->startServer($this->tmpDir, $port);

        $capturedOptions = null;
        $fetcher = new SafeRemoteImageFetcher(
            $this->fixedResolver($host, '127.0.0.1'),
            $this->loopbackOnlyPolicy(),
            new RemoteImageUrlValidator,
            new BoundedResponseReader,
            new RemoteImageInspector,
            function (array $options) use (&$capturedOptions): Client {
                $capturedOptions = $options;

                // Use the real options/handler built by production code; do not alter transport.
                return new Client($options);
            }
        );

        $result = $fetcher->fetch('http://'.$host.':'.$port.'/img.png');

        // Actual socket-level evidence from the local server.
        $lines = array_values(array_filter(explode("\n", (string) @file_get_contents($logFile))));
        $this->assertNotEmpty($lines, 'Local server did not record a request (connection did not reach pinned IP).');
        $entry = json_decode((string) $lines[0], true);
        $this->assertIsArray($entry);
        $this->assertSame('/img.png', $entry['uri'] ?? null);
        $this->assertSame('127.0.0.1', $entry['remote_addr'] ?? null, 'Actual TCP connection must reach resolver-selected IP.');
        $this->assertSame($host.':'.$port, $entry['host'] ?? null, 'Original hostname:port must be preserved in Host header.');
        $this->assertSame('GET', $entry['method'] ?? null);

        // Response integrity.
        $this->assertSame('image/png', $result->mimeType);
        $this->assertSame('png', $result->extension);
        $this->assertSame($png, $result->bytes);

        // Transport config evidence (supplementary; not a substitute for socket evidence).
        $this->assertIsArray($capturedOptions);
        $this->assertInstanceOf(HandlerStack::class, $capturedOptions['handler'] ?? null);
        $this->assertSame('', $capturedOptions['proxy'] ?? null);
        $this->assertFalse($capturedOptions['allow_redirects'] ?? null);
        $this->assertFalse($capturedOptions['http_errors'] ?? null);
        $this->assertFalse($capturedOptions['decode_content'] ?? null);
        $this->assertTrue($capturedOptions['verify'] ?? null);
        $this->assertTrue($capturedOptions['stream'] ?? null);
        $curl = $capturedOptions['curl'] ?? [];
        $this->assertSame('', $curl[CURLOPT_PROXY] ?? null);
        $this->assertTrue($curl[CURLOPT_FRESH_CONNECT] ?? false);
        $this->assertTrue($curl[CURLOPT_FORBID_REUSE] ?? false);
        $this->assertContains($curl[CURLOPT_FOLLOWLOCATION] ?? null, [false, 0], 'FOLLOWLOCATION must be disabled');
        $this->assertSame([$host.':'.$port.':127.0.0.1'], $curl[CURLOPT_RESOLVE] ?? null);
    }

    public function test_pinned_transport_fails_when_resolve_maps_hostname_to_closed_local_port(): void
    {
        if (! extension_loaded('curl')) {
            $this->markTestSkipped('curl extension not available');
        }

        $logFile = $this->tmpDir.DIRECTORY_SEPARATOR.'requests.jsonl';
        file_put_contents($this->tmpDir.DIRECTORY_SEPARATOR.'img.png', $this->pngBytes());
        $this->writeRouter($this->tmpDir);

        $serverPort = $this->findFreePort();
        $closedPort = $this->findFreePort();
        config(['services.remote_image.allowed_ports' => [80, 443, $serverPort, $closedPort]]);
        $this->startServer($this->tmpDir, $serverPort);

        $host = 'lookforge-pin-test.invalid';
        $fetcher = new SafeRemoteImageFetcher(
            $this->fixedResolver($host, '127.0.0.1'),
            $this->loopbackOnlyPolicy(),
            new RemoteImageUrlValidator,
            new BoundedResponseReader,
            new RemoteImageInspector,
            function (array $options) use ($host, $closedPort): Client {
                // Negative control: keep production options but force RESOLVE to a closed local port.
                $options['curl'][CURLOPT_RESOLVE] = [$host.':'.$closedPort.':127.0.0.1'];
                $options['connect_timeout'] = 1;
                $options['timeout'] = 2;

                return new Client($options);
            }
        );

        $this->expectException(RemoteFetchException::class);
        try {
            // URL uses closed port; RESOLVE pins that host:port to 127.0.0.1. No server listens there.
            $fetcher->fetch('http://'.$host.':'.$closedPort.'/img.png');
        } finally {
            $this->assertFileDoesNotExist($logFile, 'Pinned connection to closed local port must not reach the fixture server.');
        }
    }

    private function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    }

    private function fixedResolver(string $host, string $ip): DnsResolverInterface
    {
        return new class($host, $ip) implements DnsResolverInterface
        {
            public function __construct(private string $host, private string $ip) {}

            public function resolve(string $host): array
            {
                if (strtolower($host) === strtolower($this->host)) {
                    return ['a' => [$this->ip], 'aaaa' => [], 'a_error' => false, 'aaaa_error' => false];
                }

                return ['a' => [], 'aaaa' => [], 'a_error' => true, 'aaaa_error' => true];
            }
        };
    }

    private function loopbackOnlyPolicy(): IpAddressPolicy
    {
        // Test-only fixture: allows only loopback for local socket-level proof.
        // Never used by production wiring; production uses default IpAddressPolicy.
        return new class extends IpAddressPolicy
        {
            public function isPubliclyReachable(string $ip): bool
            {
                $normalized = $this->normalize($ip);

                return $normalized === '127.0.0.1' || $normalized === '::1';
            }
        };
    }

    private function writeRouter(string $docRoot): void
    {
        $router = <<<'PHP'
<?php
$log = __DIR__ . DIRECTORY_SEPARATOR . 'requests.jsonl';
$entry = [
    'host' => $_SERVER['HTTP_HOST'] ?? '',
    'uri' => $_SERVER['REQUEST_URI'] ?? '',
    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? '',
    'remote_port' => $_SERVER['REMOTE_PORT'] ?? '',
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'server_port' => $_SERVER['SERVER_PORT'] ?? '',
];
file_put_contents($log, json_encode($entry) . "\n", FILE_APPEND);
$png = __DIR__ . DIRECTORY_SEPARATOR . 'img.png';
header('Content-Type: image/png');
header('Content-Length: ' . filesize($png));
header('Connection: close');
readfile($png);
PHP;
        file_put_contents($docRoot.DIRECTORY_SEPARATOR.'router.php', $router);
    }

    private function findFreePort(): int
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        if ($sock === false) {
            $this->fail('Could not allocate local port.');
        }
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        if (! is_string($name) || ! preg_match('/:(\d+)$/', $name, $m)) {
            $this->fail('Could not determine allocated port.');
        }

        return (int) $m[1];
    }

    /** @return list<string> */
    private function buildPhpServerCommand(string $docRoot, int $port): array
    {
        return [PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $docRoot, $docRoot.DIRECTORY_SEPARATOR.'router.php'];
    }

    private function startServer(string $docRoot, int $port): void
    {
        $cmd = $this->buildPhpServerCommand($docRoot, $port);
        $desc = [
            0 => ['pipe', 'r'],
            1 => ['file', $docRoot.DIRECTORY_SEPARATOR.'server.out', 'a'],
            2 => ['file', $docRoot.DIRECTORY_SEPARATOR.'server.err', 'a'],
        ];
        $this->serverProc = proc_open($cmd, $desc, $this->pipes, $docRoot);
        $this->assertIsResource($this->serverProc, 'Failed to start local PHP built-in server.');
        $this->waitForServer($port);
    }

    private function waitForServer(int $port): void
    {
        $deadline = microtime(true) + 5;
        do {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if (is_resource($fp)) {
                fclose($fp);

                return;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('Local PHP server did not start on 127.0.0.1:'.$port);
    }

    private function stopServer(): void
    {
        if (is_resource($this->serverProc)) {
            @proc_terminate($this->serverProc);
            @proc_close($this->serverProc);
        }
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                @fclose($pipe);
            }
        }
        $this->pipes = [];
        $this->serverProc = null;
    }
}
