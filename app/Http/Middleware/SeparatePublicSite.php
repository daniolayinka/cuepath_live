<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SeparatePublicSite
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (config('customer.separate_hosts')) {
            $publicHost = parse_url(config('customer.public_url'), PHP_URL_HOST);
            $appHost = parse_url(config('customer.app_url'), PHP_URL_HOST);
            abort_unless(in_array($request->getHost(), [$publicHost, 'www.'.$publicHost, $appHost], true), 404);
            $publicPage = $request->is('/', 'features', 'pricing');
            if ($request->getHost() !== $appHost && ! $publicPage) {
                abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);

                return redirect()->away(rtrim(config('customer.app_url'), '/').$request->getRequestUri());
            }
            if ($request->getHost() === $appHost && $request->is('features', 'pricing')) {
                return redirect()->away(rtrim(config('customer.public_url'), '/').$request->getRequestUri());
            }
        }

        return $next($request);
    }
}
