<?php

namespace App\Http\Middleware;

use Closure;

/**
 * HSTS is emitted for production requests over HTTPS. A one-year max-age
 * matches industry best practice; includeSubDomains covers any subdomain
 * of the configured APP_URL. The "preload" directive is omitted because
 * it was not explicitly chosen for this project — adding it later is a
 * simple config change if the browser preload list is desired.
 */
class ForceHsts
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        // Trust is handled by Laravel's trusted-proxy middleware. Only emit HSTS
        // when the request is considered secure by the framework.
        if (config('app.env') === 'production' && $request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }
}
