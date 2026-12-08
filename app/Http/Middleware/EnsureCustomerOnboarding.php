<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerOnboarding
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->onboarding_required) {
            return redirect()->route($request->user()->hasVerifiedEmail() ? 'onboarding' : 'verification.notice');
        }

        return $next($request);
    }
}
