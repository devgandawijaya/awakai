<?php

namespace App\Core\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Menerapkan standar header keamanan produksi (OWASP / PCI-DSS compliance).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Hapus fingerprint server PHP
        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        // Proteksi Clickjacking
        $response->headers->set('X-Frame-Options', 'DENY');

        // Mencegah MIME sniffing
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Proteksi XSS pada browser lama
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // Referrer Privacy
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // HTTP Strict Transport Security (HSTS) - 1 tahun durasi
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');

        // Content Security Policy (CSP)
        $swaggerOrigin = $request->is('docs') ? ' https://unpkg.com' : '';
        $csp = "default-src 'self'; " .
               "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://app.midtrans.com https://app.sandbox.midtrans.com https://js.stripe.com{$swaggerOrigin}; " .
               "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$swaggerOrigin}; " .
               "font-src 'self' data: https://fonts.gstatic.com; " .
               "img-src 'self' data: blob: https:; " .
               "connect-src 'self' https: wss:; " .
               "frame-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com https://js.stripe.com;";

        $response->headers->set('Content-Security-Policy', $csp);

        // Permission Policy
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        return $response;
    }
}
