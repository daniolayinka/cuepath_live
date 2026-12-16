<?php

namespace App\Http\Middleware;

use App\ConnectAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureConnectAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        app(ConnectAccess::class)->enabled();
        if (! $request->user()) {
            if ($request->getPathInfo() !== '/connect' || ! $request->session()->has('connect.destination')) {
                $request->session()->put('connect.destination', $request->getPathInfo());
            }

            return redirect()->route('connect.login');
        }
        if ($request->user()->onboarding_required && ! $request->user()->hasVerifiedEmail()) {
            if ($request->getPathInfo() !== '/connect' || ! $request->session()->has('connect.destination')) {
                $request->session()->put('connect.destination', $request->getPathInfo());
            }

            return redirect()->route('connect.verification.notice');
        }

        return $next($request);
    }
}
