<?php

namespace App\Services\RemoteFetch;

class NativeDnsResolver implements DnsResolverInterface
{
    public function resolve(string $host): array
    {
        $a = @dns_get_record($host, DNS_A);
        $aaaa = @dns_get_record($host, DNS_AAAA);

        $aRecords = $a === false ? [] : $a;
        $aaaaRecords = $aaaa === false ? [] : $aaaa;

        return [
            'a' => array_values(array_filter(array_map(fn (array $r) => $r['ip'] ?? null, $aRecords), 'is_string')),
            'aaaa' => array_values(array_filter(array_map(fn (array $r) => $r['ipv6'] ?? null, $aaaaRecords), 'is_string')),
            'a_error' => $a === false,
            'aaaa_error' => $aaaa === false,
        ];
    }
}
