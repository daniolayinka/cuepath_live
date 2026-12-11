<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $ownerInactive = $user?->account_owner_id && ! User::whereKey($user->account_owner_id)->where('is_active', true)->exists();
        if ($user && (! $user->is_active || $ownerInactive || (int) $request->session()->get('auth_version', 0) !== (int) $user->session_version)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'Your workspace access has been removed.');
        }

        return $next($request);
    }
}
