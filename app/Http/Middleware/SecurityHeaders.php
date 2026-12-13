<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers on every page and API answer (security check,
 * 2026-12-13). Files under public/ (built assets, uploads) are served by the
 * PHP server without passing through here; the HSTS a page sends still covers
 * the whole site.
 *
 * There is no full Content-Security-Policy yet: the shell loads Google Fonts,
 * inline JSON-LD and images from several hosts, and a policy that missed one
 * would break the page. The one directive here only stops other sites from
 * framing Kere.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Content-Security-Policy', "frame-ancestors 'self'");
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Only over HTTPS: a browser ignores it on plain HTTP, and local
        // development runs on http://127.0.0.1.
        if ($request->secure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // PHP announces its exact version on every answer; nobody needs it.
        header_remove('X-Powered-By');
        $headers->remove('X-Powered-By');

        return $response;
    }
}
