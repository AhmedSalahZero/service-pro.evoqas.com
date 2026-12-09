<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the standard browser-protection headers to every web page:
 *  - X-Content-Type-Options : the browser must not guess file types
 *  - X-Frame-Options        : the app cannot be shown inside another site's frame
 *  - Referrer-Policy        : limits what is told to other sites about where you came from
 *  - Permissions-Policy     : switches off camera, microphone and location for the app
 *  - Strict-Transport-Security : "always use https" (sent only on https requests)
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
