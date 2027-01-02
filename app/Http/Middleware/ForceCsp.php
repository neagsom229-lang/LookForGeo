<?php

namespace App\Http\Middleware;

use Closure;

class ForceCsp
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        $appOrigin = $this->appOrigin();

        $connectSrc = "'self'".($appOrigin ? ' '.$appOrigin : '').' https://unpkg.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://server.arcgisonline.com';
        $imgSrc = "'self' data: blob: https://res.cloudinary.com https://tile.openstreetmap.org https://*.tile.openstreetmap.org https://server.arcgisonline.com https://cdn.jsdelivr.net https://unpkg.com https://*.googleapis.com https://*.gstatic.com https://maps.gstatic.com https://*.ggpht.com";

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; "
            ."script-src 'self' https://cdnjs.cloudflare.com https://unpkg.com https://cdn.jsdelivr.net 'unsafe-inline'; "
            ."style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com https://unpkg.com; "
            ."font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
            ."connect-src {$connectSrc}; "
            ."img-src {$imgSrc}; "
            ."frame-src 'self' https://www.google.com https://maps.google.com https://www.google.com/maps; "
            ."object-src 'none'; "
            ."base-uri 'self'; "
            ."form-action 'self'; "
            ."frame-ancestors 'self'"
        );

        return $response;
    }

    /**
     * Derive the scheme+host(+port) origin from config('app.url') so the
     * CSP follows the environment instead of a hardcoded deploy host.
     */
    private function appOrigin(): string
    {
        $url = (string) config('app.url', '');
        $parts = parse_url($url);

        if (empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $origin = $parts['scheme'].'://'.$parts['host'];

        if (! empty($parts['port'])) {
            $origin .= ':'.$parts['port'];
        }

        return $origin;
    }
}
