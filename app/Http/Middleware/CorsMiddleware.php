<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Minimal CORS middleware — sets headers for known origins only.
 * Unknown origins get no CORS headers (browser blocks them naturally).
 *
 * Public endpoints (GET /api/v1/public/*) also allow external embed origins
 * listed in the EMBED_ALLOWED_ORIGINS env variable (comma-separated).
 * These endpoints return public data only and use credentials:'omit', so
 * we can safely respond with Access-Control-Allow-Origin: <exact-origin>
 * (never a wildcard, to stay compatible with the Vary: Origin caching strategy).
 */
class CorsMiddleware
{
    /** Origins allowed to call authenticated / credentialed endpoints */
    private function allowedOrigins(): array
    {
        return array_filter([
            'http://localhost:3000',
            'http://127.0.0.1:3000',
            'http://localhost:3001',
            'http://127.0.0.1:3001',
            config('services.frontend.url'),          // e.g. https://arabacademy.com
            config('services.frontend.admin_url'),    // e.g. https://admin.arabacademy.com
        ]);
    }

    /**
     * External embed origins allowed on public (unauthenticated) GET endpoints only.
     * Configured via config/cors.php (EMBED_ALLOWED_ORIGINS env variable).
     */
    private function embedOrigins(): array
    {
        $origins = config('cors.embed_allowed_origins', []);

        return is_array($origins) ? $origins : [];
    }

    /** True when the request is a public read-only endpoint (the embed widget uses these) */
    private function isPublicEndpoint(Request $request): bool
    {
        return $request->is('api/v1/public/*') && $request->isMethod('GET');
    }

    public function handle(Request $request, Closure $next): Response
    {
        $origin  = (string) $request->header('Origin', '');
        $allowed = $this->resolveOrigin($origin, $request);

        // Preflight OPTIONS — respond immediately, no further processing
        if ($request->isMethod('OPTIONS')) {
            return $this->withCorsHeaders(response('', 204), $allowed, $origin);
        }

        // Let Laravel handle the request normally (exceptions handled by framework)
        $response = $next($request);

        return $this->withCorsHeaders($response, $allowed, $origin);
    }

    private function resolveOrigin(string $origin, Request $request): ?string
    {
        // Known first-party origins always allowed
        if (in_array($origin, $this->allowedOrigins(), true)) {
            return $origin;
        }

        // Allow any localhost / 127.0.0.1 port in local environment (Flutter Web random ports, Next.js, etc.)
        if (app()->environment('local', 'testing') && preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin)) {
            return $origin;
        }

        // External embed origins allowed on public GET endpoints only
        if ($this->isPublicEndpoint($request) && in_array($origin, $this->embedOrigins(), true)) {
            return $origin;
        }
        return null;
    }

    private function withCorsHeaders(Response $response, ?string $allowed, string $origin): Response
    {
        if ($allowed === null) {
            // Unknown origin — don't set CORS headers; browser will block it
            return $response;
        }

        $response->headers->set('Access-Control-Allow-Origin',      $allowed);
        $response->headers->set('Access-Control-Allow-Methods',     'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers',     'Content-Type, Accept, Authorization, X-Requested-With, X-XSRF-TOKEN');
        $response->headers->set('Access-Control-Allow-Credentials', 'true');
        $response->headers->set('Access-Control-Max-Age',           '86400');
        // Critical for Cloudflare/CDN: vary per Origin so cached responses aren't served cross-origin
        $response->headers->set('Vary', 'Origin');

        return $response;
    }
}
