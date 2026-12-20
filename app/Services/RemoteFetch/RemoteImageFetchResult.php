<?php

namespace App\Services\RemoteFetch;

class RemoteImageFetchResult
{
    public function __construct(
        public readonly string $bytes,
        public readonly string $mimeType,
        public readonly string $extension,
        public readonly int $byteCount,
    ) {}
}
