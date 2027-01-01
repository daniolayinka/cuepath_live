<?php

namespace App\Http\Middleware;

use App\AdminAudit;
use App\StaffAccess;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffAccess
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! StaffAccess::allows($request->user(), 'admin.access')) {
            if (! $request->isMethod('GET') || $request->expectsJson()) {
                abort(403, 'This account does not have staff access. Sign in with a staff account.');
            }

            return Inertia::render('AdminAccessDenied', [
                'email' => $request->user()->email,
                'urls' => ['logout' => route('logout'), 'studio' => route('studio')],
            ])->toResponse($request)->setStatusCode(403);
        }

        $response = $next($request);
        if ($response->isSuccessful() && $request->isMethod('GET') && $request->routeIs('admin.index', 'admin.staff', 'admin.accounts', 'admin.accounts.show', 'admin.payments', 'admin.audit', 'admin.content.*', 'admin.campaigns*', 'admin.plans', 'admin.marketing', 'admin.operations')) {
            AdminAudit::record($request->user()->id, $request->route()->getName());
        }

        return $response;
    }
}
