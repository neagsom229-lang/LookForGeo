<?php

namespace App\Services\RemoteFetch;

interface DnsResolverInterface
{
    /**
     * @return array{a: list<string>, aaaa: list<string>, a_error: bool, aaaa_error: bool}
     */
    public function resolve(string $host): array;
}
