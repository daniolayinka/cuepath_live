<?php

namespace App\Http\Middleware;

use App\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLiveInputsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('live-inputs.enabled'), 404);
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'live_inputs');

        return $next($request);
    }
}
