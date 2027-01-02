<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CustomerSecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', $request->is('/') ? 'camera=(self), geolocation=(), microphone=(self)' : 'camera=(), geolocation=(), microphone=(self)');
        if (! $request->routeIs('programme.link') && ! $request->is('output/*', 'projector/*')) {
            $response->headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if ($request->is('staff-invitations/*')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if ($request->routeIs('public.*')) {
            $response->headers->set('Cache-Control', 'no-store');
        }
        if ($request->user() || $request->is('email-preferences/*', 'staff-invitations/*', 'admin', 'admin/*', 'login', 'register', 'forgot-password', 'reset-password/*', 'verify-email*', 'auth/*', 'billing*', 'companion', 'studio/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
