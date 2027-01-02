<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\Models\User;
use App\StaffAccess;
use App\WorkspaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route(StaffAccess::allows($request->user(), 'admin.access') ? 'admin.index' : ($request->user()->onboarding_required ? ($request->user()->hasVerifiedEmail() ? 'onboarding' : 'verification.notice') : app(WorkspaceAccess::class)->landingRoute($request->user())));
        }

        return Inertia::render('Auth', ['setup' => ! User::exists(), 'mode' => 'login', 'googleEnabled' => GoogleAuthController::enabled(), 'status' => $request->session()->get('status')]);
    }

    public function setup(Request $request): RedirectResponse
    {
        abort_if(User::exists(), 403, 'The studio already has an owner.');
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:255'], 'password' => ['required', 'confirmed', Password::min(12)]]);
        $user = Cache::lock('studio-first-owner', 10)->block(5, function () use ($data) {
            return DB::transaction(function () use ($data) {
                abort_if(User::exists(), 403);
                $user = new User($data);
                $user->trial_eligible = config('billing.trial_signups');
                $user->save();
                StudioState::create(['id' => 1, 'user_id' => $user->id, 'output_token' => Str::random(64), 'branding' => StudioState::defaultBranding()]);

                return $user;
            });
        });
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $request->user()->session_version);

        return redirect()->route(app(WorkspaceAccess::class)->landingRoute($request->user()));
    }

    public function login(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt([...$credentials, 'is_active' => true], false)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $request->user()->session_version);

        if (StaffAccess::allows($request->user(), 'admin.access')) {
            return redirect()->intended(route('admin.index'));
        }

        if ($request->user()->onboarding_required) {
            return redirect()->route($request->user()->hasVerifiedEmail() ? 'onboarding' : 'verification.notice');
        }

        if ($request->session()->get('url.intended') === route('studio')) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended(route(app(WorkspaceAccess::class)->landingRoute($request->user())));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
