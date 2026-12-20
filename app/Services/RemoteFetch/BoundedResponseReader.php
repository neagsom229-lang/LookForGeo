<?php

namespace App\Services\RemoteFetch;

use Psr\Http\Message\ResponseInterface;

class BoundedResponseReader
{
    public function read(ResponseInterface $response, int $maxBytes, float $overallDeadline): string
    {
        $body = $response->getBody();
        $data = '';
        $total = 0;

        while (! $body->eof()) {
            if (microtime(true) > $overallDeadline) {
                $body->close();
                throw new RemoteFetchException('Remote image fetch deadline exceeded.');
            }
            $chunk = $body->read(8192);
            if ($chunk === '') {
                break;
            }
            $total += strlen($chunk);
            if ($total > $maxBytes) {
                $body->close();
                throw new RemoteFetchException('Remote image is too large.');
            }
            $data .= $chunk;
        }

        $body->close();

        if ($total <= 0) {
            throw new RemoteFetchException('Remote image response was empty.');
        }

        return $data;
    }
}
