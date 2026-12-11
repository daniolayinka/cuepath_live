<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminSession
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $verification = $request->session()->get('admin_verification', []);
        if (($verification['user_id'] ?? null) !== $request->user()->id
            || ($verification['version'] ?? null) !== $request->user()->staff_access_version
            || ($verification['verified_at'] ?? 0) <= now()->subHours(8)->timestamp) {
            $request->session()->forget('admin_verification');

            return $request->expectsJson()
                ? response()->json(['message' => 'Verify your staff session to continue.'], 403)
                : redirect()->route('admin.verify');
        }

        return $next($request);
    }
}
