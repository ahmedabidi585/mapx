<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-site');

        // Prevent caching of API responses containing tokens, wallets, files, or customer data.
        if ($request->is('api/*')) {
            $existing = (string) $response->headers->get('Cache-Control', '');
            if (! str_contains($existing, 'no-store')) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Remove revealing PHP/server fingerprints when present.
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
