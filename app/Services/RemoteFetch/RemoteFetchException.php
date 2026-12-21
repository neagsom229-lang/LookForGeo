<?php

namespace App\Services\RemoteFetch;

class RemoteFetchException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $publicMessage = 'That image could not be fetched safely.',
        public readonly int $status = 400,
    ) {
        parent::__construct($message);
    }
}
