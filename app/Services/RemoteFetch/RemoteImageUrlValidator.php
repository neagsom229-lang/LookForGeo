<?php

namespace App\Services\RemoteFetch;

use GuzzleHttp\Psr7\Uri;

class RemoteImageUrlValidator
{
    /** @param list<int> $allowedPorts */
    public function validateAndNormalize(string $url, array $allowedPorts = [80, 443], bool $allowHttp = true): Uri
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new RemoteFetchException('Invalid URL.');
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new RemoteFetchException('Invalid URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, $allowHttp ? ['http', 'https'] : ['https'], true)) {
            throw new RemoteFetchException('Only HTTP/HTTPS image URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || str_contains($url, '@')) {
            throw new RemoteFetchException('URL userinfo is not allowed.');
        }

        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || str_contains($host, '%')) {
            throw new RemoteFetchException('Invalid URL host.');
        }

        $host = $this->normalizeHost($host);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, $allowedPorts, true)) {
            throw new RemoteFetchException('URL port is not allowed.');
        }

        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return new Uri($scheme.'://'.$this->formatHostForUri($host).':'.$port.$path.$query);
    }

    public function normalizeHost(string $host): string
    {
        $host = trim($host, " \t\n\r\0\x0B.");
        $hostLower = strtolower($host);
        if ($hostLower === '' || str_contains($hostLower, '/') || str_contains($hostLower, '\\')) {
            throw new RemoteFetchException('Invalid URL host.');
        }

        // IP literals: validate/canonicalize via policy.
        $ipPolicy = new IpAddressPolicy;
        $normalizedIp = $ipPolicy->normalize($hostLower);
        if ($normalizedIp !== null) {
            return $normalizedIp;
        }

        // IDN hostnames: normalize to ASCII.
        if (preg_match('/[^\x20-\x7e]/', $hostLower)) {
            if (! function_exists('idn_to_ascii')) {
                throw new RemoteFetchException('IDN hostname cannot be safely normalized.');
            }
            $ascii = idn_to_ascii($hostLower, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false || $ascii === '') {
                throw new RemoteFetchException('Invalid IDN hostname.');
            }
            $hostLower = strtolower($ascii);
        }

        if (! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $hostLower)) {
            throw new RemoteFetchException('Invalid hostname.');
        }

        return $hostLower;
    }

    private function formatHostForUri(string $host): string
    {
        return str_contains($host, ':') ? '['.$host.']' : $host;
    }
}
