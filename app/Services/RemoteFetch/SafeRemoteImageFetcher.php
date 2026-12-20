<?php

namespace App\Services\RemoteFetch;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\ResponseInterface;

class SafeRemoteImageFetcher
{
    /** @param null|callable(array<string,mixed>):Client $clientFactory */
    public function __construct(
        private readonly DnsResolverInterface $dns = new NativeDnsResolver,
        private readonly IpAddressPolicy $ipPolicy = new IpAddressPolicy,
        private readonly RemoteImageUrlValidator $validator = new RemoteImageUrlValidator,
        private readonly BoundedResponseReader $reader = new BoundedResponseReader,
        private readonly RemoteImageInspector $inspector = new RemoteImageInspector,
        private $clientFactory = null,
    ) {}

    public function fetch(string $url): RemoteImageFetchResult
    {
        $maxBytes = (int) config('services.remote_image.max_bytes', 5 * 1024 * 1024);
        $maxRedirects = (int) config('services.remote_image.max_redirects', 5);
        $connectTimeout = (float) config('services.remote_image.connect_timeout_seconds', 5);
        $timeout = (float) config('services.remote_image.timeout_seconds', 15);
        $readTimeout = (float) config('services.remote_image.read_timeout_seconds', 10);
        $overallDeadline = microtime(true) + (float) config('services.remote_image.max_total_seconds', 20);
        $allowedPorts = array_values(array_map('intval', (array) config('services.remote_image.allowed_ports', [80, 443])));

        $current = $this->validator->validateAndNormalize($url, $allowedPorts, true);
        $previousScheme = strtolower($current->getScheme());

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $this->assertDeadline($overallDeadline);

            $scheme = strtolower($current->getScheme());
            if ($scheme === 'http' && $previousScheme === 'https') {
                throw new RemoteFetchException('HTTPS to HTTP downgrade is not allowed.');
            }
            $previousScheme = $scheme;

            [$pinnedIp, $host, $port] = $this->resolveAndValidate($current, $overallDeadline);
            $response = $this->requestPinned($current, $host, $port, $pinnedIp, $connectTimeout, $timeout, $readTimeout, $overallDeadline, $maxBytes);

            $status = $response->getStatusCode();
            $location = $this->headerValue($response, 'Location');
            if ($status >= 300 && $status < 400 && $location !== null) {
                if ($hop === $maxRedirects) {
                    throw new RemoteFetchException('Too many redirects.');
                }
                $next = UriResolver::resolve($current, new Uri($location));
                $current = $this->validator->validateAndNormalize((string) $next, $allowedPorts, true);

                continue;
            }

            if ($status < 200 || $status >= 300) {
                throw new RemoteFetchException('Remote image request failed.', 'Could not fetch image from URL.', 400);
            }

            $this->validateResponseHeaders($response, $maxBytes);
            $bytes = $this->reader->read($response, $maxBytes, $overallDeadline);
            $detected = $this->inspector->inspect($bytes);

            return new RemoteImageFetchResult($bytes, $detected['mime'], $detected['extension'], strlen($bytes));
        }

        throw new RemoteFetchException('Too many redirects.');
    }

    /** @return array{0:string,1:string,2:int} */
    private function resolveAndValidate(Uri $uri, float $overallDeadline): array
    {
        $this->assertDeadline($overallDeadline);
        $host = strtolower($uri->getHost());
        $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);

        $ipLiteral = $this->ipPolicy->normalize($host);
        if ($ipLiteral !== null) {
            if (! $this->ipPolicy->isPubliclyReachable($ipLiteral)) {
                throw new RemoteFetchException('Blocked destination IP.');
            }

            return [$ipLiteral, $host, $port];
        }

        $asciiHost = $this->validator->normalizeHost($host);
        $answers = $this->dns->resolve($asciiHost);
        $this->assertDeadline($overallDeadline);

        $ips = [];
        foreach (['a' => $answers['a'], 'aaaa' => $answers['aaaa']] as $records) {
            foreach ($records as $ip) {
                $normalized = $this->ipPolicy->normalize((string) $ip);
                if ($normalized === null || ! $this->ipPolicy->isPubliclyReachable($normalized)) {
                    throw new RemoteFetchException('DNS answer contained blocked or invalid IP.');
                }
                $ips[] = $normalized;
            }
        }

        // Actual resolver failure is fail-closed (distinct from empty/NODATA).
        if ($answers['a_error'] || $answers['aaaa_error']) {
            throw new RemoteFetchException('DNS resolution failed.');
        }

        if ($ips === []) {
            throw new RemoteFetchException('DNS resolution failed.');
        }

        return [$ips[0], $asciiHost, $port];
    }

    private function requestPinned(Uri $uri, string $host, int $port, string $ip, float $connectTimeout, float $timeout, float $readTimeout, float $overallDeadline, int $maxBytes): ResponseInterface
    {
        $this->assertDeadline($overallDeadline);
        if (! extension_loaded('curl')) {
            throw new RemoteFetchException('Secure fetch transport unavailable.');
        }

        $remaining = max(0.1, $overallDeadline - microtime(true));
        $perRequestTimeout = min($timeout, $remaining);

        $resolveIp = str_contains($ip, ':') ? '['.$ip.']' : $ip;
        $handler = new CurlHandler;
        $stack = HandlerStack::create($handler);

        $options = [
            'handler' => $stack,
            'allow_redirects' => false,
            'http_errors' => false,
            'decode_content' => false,
            'proxy' => '',
            'connect_timeout' => min($connectTimeout, $perRequestTimeout),
            'timeout' => $perRequestTimeout,
            'read_timeout' => min($readTimeout, $perRequestTimeout),
            'stream' => true,
            'verify' => true,
            'headers' => [
                'User-Agent' => 'TraceGeo/1.0 (https://lookforgeo.onrender.com)',
                'Accept' => 'image/*,*/*;q=0.8',
                'Accept-Encoding' => 'identity',
            ],
            'curl' => [
                CURLOPT_PROXY => '',
                CURLOPT_FRESH_CONNECT => true,
                CURLOPT_FORBID_REUSE => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_RESOLVE => [$host.':'.$port.':'.$resolveIp],
            ],
            'on_headers' => function (ResponseInterface $response) use ($maxBytes): void {
                $this->validateResponseHeaders($response, $maxBytes);
            },
        ];
        $client = is_callable($this->clientFactory) ? ($this->clientFactory)($options) : new Client($options);

        try {
            return $client->request('GET', (string) $uri);
        } catch (RemoteFetchException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RemoteFetchException('Remote image request failed: '.$e->getMessage(), 'Could not fetch that image. Please retry.', 400);
        }
    }

    private function validateResponseHeaders(ResponseInterface $response, int $maxBytes): void
    {
        $contentLengthValues = $response->getHeader('Content-Length');
        if (count($contentLengthValues) > 1) {
            throw new RemoteFetchException('Ambiguous Content-Length header.');
        }
        if (count($contentLengthValues) === 1) {
            $value = trim($contentLengthValues[0]);
            if ($value === '' || ! preg_match('/^\d+$/', $value)) {
                throw new RemoteFetchException('Invalid Content-Length header.');
            }
            if ((int) $value > $maxBytes) {
                throw new RemoteFetchException('Remote image is too large.');
            }
        }

        $te = $response->getHeader('Transfer-Encoding');
        $cl = $response->getHeader('Content-Length');
        if (! empty($te) && ! empty($cl)) {
            throw new RemoteFetchException('Ambiguous transfer framing.');
        }

        $encoding = $response->getHeaderLine('Content-Encoding');
        if ($encoding !== '' && strtolower(trim($encoding)) !== 'identity') {
            throw new RemoteFetchException('Unexpected content encoding.');
        }
    }

    private function headerValue(ResponseInterface $response, string $name): ?string
    {
        if (! $response->hasHeader($name)) {
            return null;
        }
        $value = trim($response->getHeaderLine($name));

        return $value === '' ? null : $value;
    }

    private function assertDeadline(float $overallDeadline): void
    {
        if (microtime(true) > $overallDeadline) {
            throw new RemoteFetchException('Remote image fetch deadline exceeded.');
        }
    }
}
