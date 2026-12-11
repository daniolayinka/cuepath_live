<?php

namespace App\Http\Middleware;

use App\CustomerJourney;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordCustomerJourney
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->isMethod('GET') && $request->routeIs('public.home', 'public.features', 'public.blog', 'pricing')) {
            app(CustomerJourney::class)->captureAcquisition($request);
        }
        $response = $next($request);
        $studioAction = $request->user() && $request->is('studio/*') && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        if ($response->isSuccessful() && ($studioAction || ($request->isMethod('GET') && $request->routeIs('public.home', 'public.features', 'public.blog', 'pricing', 'studio')))) {
            $key = 'journey_last_'.($studioAction ? 'studio_used' : $request->route()->getName());
            if ($request->session()->get($key, 0) < now()->subMinutes(30)->timestamp) {
                app(CustomerJourney::class)->record($studioAction ? 'studio_used' : ($request->routeIs('studio') ? 'studio_opened' : 'page_view'), $request->user(), ['page' => $studioAction ? 'studio_action' : $request->route()->getName()], $request);
                $request->session()->put($key, now()->timestamp);
            }
        }

        return $response;
    }
}
