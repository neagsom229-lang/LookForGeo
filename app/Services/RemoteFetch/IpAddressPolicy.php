<?php

namespace App\Services\RemoteFetch;

class IpAddressPolicy
{
    public function isPubliclyReachable(string $ip): bool
    {
        $normalized = $this->normalize($ip);
        if ($normalized === null) {
            return false;
        }

        $binary = @inet_pton($normalized);
        if ($binary === false) {
            return false;
        }

        $len = strlen($binary);
        if ($len === 4) {
            return $this->isPublicIpv4($binary);
        }
        if ($len === 16) {
            return $this->isPublicIpv6($binary);
        }

        return false;
    }

    public function normalize(string $ip): ?string
    {
        $ip = trim($ip);
        if ($ip === '' || str_contains($ip, '%')) {
            return null;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // Canonical dotted-decimal only; reject hex/octal/shortened/integer forms.
            if (! preg_match('/^(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?:\.(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)){3}$/', $ip)) {
                return null;
            }

            return $ip;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $binary = @inet_pton($ip);
            if ($binary === false) {
                return null;
            }
            $packed = inet_ntop($binary);

            return $packed === false ? null : strtolower($packed);
        }

        return null;
    }

    private function isPublicIpv4(string $bin): bool
    {
        $ranges = [
            ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8],
            ['169.254.0.0', 16], ['172.16.0.0', 12], ['192.0.0.0', 29], ['192.0.2.0', 24],
            ['192.168.0.0', 16], ['198.18.0.0', 15], ['198.51.100.0', 24], ['203.0.113.0', 24],
            ['224.0.0.0', 4], ['240.0.0.0', 4], ['255.255.255.255', 32],
        ];
        foreach ($ranges as [$net, $prefix]) {
            if ($this->inCidr($bin, $net, $prefix)) {
                return false;
            }
        }

        return true;
    }

    private function isPublicIpv6(string $bin): bool
    {
        // IPv4-mapped ::ffff:0:0/96 - unwrap and apply IPv4 rules.
        if ($this->inCidr($bin, '::ffff:0:0', 96)) {
            $ipv4 = inet_ntop(substr($bin, 12, 4));

            return is_string($ipv4) && $this->isPubliclyReachable($ipv4);
        }

        $blocked = [
            ['::', 128], ['::1', 128], ['100::', 64], ['64:ff9b::', 96], ['64:ff9b:1::', 48],
            ['2001::', 32], ['2001:2::', 48], ['2001:db8::', 32], ['fc00::', 7], ['fe80::', 10], ['ff00::', 8],
        ];
        foreach ($blocked as [$net, $prefix]) {
            if ($this->inCidr($bin, $net, $prefix)) {
                return false;
            }
        }

        return true;
    }

    private function inCidr(string $binIp, string $net, int $prefix): bool
    {
        $binNet = @inet_pton($net);
        if ($binNet === false || strlen($binNet) !== strlen($binIp)) {
            return false;
        }
        $bytes = intdiv($prefix, 8);
        $bits = $prefix % 8;
        if ($bytes > 0 && substr($binIp, 0, $bytes) !== substr($binNet, 0, $bytes)) {
            return false;
        }
        if ($bits === 0) {
            return true;
        }
        $mask = (~((1 << (8 - $bits)) - 1)) & 0xFF;

        return (ord($binIp[$bytes]) & $mask) === (ord($binNet[$bytes]) & $mask);
    }
}
