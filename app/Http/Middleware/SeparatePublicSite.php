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
            $localCallback = parse_url(config('services.google.redirect', '') ?: '');
            $localBridge = config('app.env') === 'local'
                && is_array($localCallback)
                && in_array($localCallback['host'] ?? '', ['localhost', '127.0.0.1'], true)
                && in_array($localCallback['scheme'] ?? '', ['http', 'https'], true)
                && $request->getSchemeAndHttpHost() === $localCallback['scheme'].'://'.$localCallback['host'].(isset($localCallback['port']) ? ':'.$localCallback['port'] : '');
            $appRequest = $request->getHost() === $appHost || $localBridge;
            abort_unless($appRequest || in_array($request->getHost(), [$publicHost, 'www.'.$publicHost], true), 404);
            $publicPage = $request->is('/', 'features', 'pricing');
            if (! $appRequest && ! $publicPage) {
                abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);

                return redirect()->away(rtrim(config('customer.app_url'), '/').$request->getRequestUri());
            }
            if ($appRequest && $request->is('features', 'pricing')) {
                return redirect()->away(rtrim(config('customer.public_url'), '/').$request->getRequestUri());
            }
        }

        return $next($request);
    }
}
