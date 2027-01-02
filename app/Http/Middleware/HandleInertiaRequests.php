<?php

namespace App\Http\Middleware;

use App\AuthPresentation;
use App\StaffAccess;
use App\WorkspaceAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [...parent::share($request), 'authPresentation' => fn () => $request->is('login', 'register', 'forgot-password', 'reset-password/*', 'verify-email', 'onboarding') ? app(AuthPresentation::class)->published() : ['images' => (object) []], 'publicSiteUrl' => config('customer.public_url'), 'adminUrl' => fn () => $request->user() && StaffAccess::allows($request->user(), 'admin.access') ? route('admin.index') : null, 'plan' => fn () => $request->user() && ! $request->user()->onboarding_required ? app(WorkspaceAccess::class)->summary($request->user()) : null, 'user' => fn () => $request->user() ? [...$request->user()->only('id', 'name', 'email'), 'profile_photo_url' => $request->user()->profilePhotoUrl(), 'has_uploaded_photo' => $request->user()->profile_photo_path !== null, 'is_owner' => $request->user()->isOwner(), 'workspace_id' => $request->user()->workspaceId()] : null];
    }
}
