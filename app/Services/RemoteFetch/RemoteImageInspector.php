<?php

namespace App\Services\RemoteFetch;

class RemoteImageInspector
{
    /** @return array{mime:string,extension:string} */
    public function inspect(string $bytes): array
    {
        $mime = $this->detectMime($bytes);
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (! isset($allowed[$mime])) {
            throw new RemoteFetchException('URL does not point to a supported image type.');
        }

        $this->validateDimensions($bytes, $mime);

        return ['mime' => $mime, 'extension' => $allowed[$mime]];
    }

    private function detectMime(string $bytes): string
    {
        $len = strlen($bytes);
        if ($len >= 3 && str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if ($len >= 8 && str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }
        if ($len >= 6 && (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a'))) {
            return 'image/gif';
        }
        if ($len >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        if ($len >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'AVI ') {
            return 'application/octet-stream';
        }
        if (str_contains(substr($bytes, 0, 256), '<svg') || str_starts_with(ltrim($bytes), '<svg')) {
            return 'image/svg+xml';
        }

        return 'application/octet-stream';
    }

    private function validateDimensions(string $bytes, string $mime): void
    {
        $maxWidth = (int) config('services.remote_image.max_width', 6000);
        $maxHeight = (int) config('services.remote_image.max_height', 6000);
        $maxPixels = (int) config('services.remote_image.max_pixels', 24000000);

        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw new RemoteFetchException('Image content could not be validated.');
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width <= 0 || $height <= 0) {
            throw new RemoteFetchException('Image content could not be validated.');
        }
        if ($width > $maxWidth || $height > $maxHeight || ($width * $height) > $maxPixels) {
            throw new RemoteFetchException('Image dimensions are too large.');
        }

        // Full decode check when decoder is available (fail closed for unsupported decoder).
        if ($mime === 'image/jpeg') {
            if (! function_exists('imagecreatefromstring')) {
                throw new RemoteFetchException('Image decoder unavailable.');
            }
            $img = @imagecreatefromstring($bytes);
            if ($img === false) {
                throw new RemoteFetchException('Image content could not be decoded.');
            }
            imagedestroy($img);

            return;
        }

        if (in_array($mime, ['image/png', 'image/gif', 'image/webp'], true)) {
            if (! function_exists('imagecreatefromstring')) {
                throw new RemoteFetchException('Image decoder unavailable.');
            }
            $img = @imagecreatefromstring($bytes);
            if ($img === false) {
                throw new RemoteFetchException('Image content could not be decoded.');
            }
            imagedestroy($img);
        }
    }
}
