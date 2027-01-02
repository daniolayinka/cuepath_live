<?php

namespace App\Http\Controllers;

use App\CustomerJourney;
use App\Models\StudioState;
use App\Models\User;
use App\WorkspaceAccess;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerAuthController extends Controller
{
    public function registerForm(): Response
    {
        return Inertia::render('Auth', ['mode' => 'register', 'googleEnabled' => GoogleAuthController::enabled()]);
    }

    public function register(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
            'marketing_opt_in' => ['nullable', 'boolean'],
        ]);
        $user = new User(Arr::only($data, ['name', 'email', 'password']));
        $user->trial_eligible = config('billing.trial_signups');
        $user->onboarding_required = true;
        $user->marketing_opt_in = (bool) ($data['marketing_opt_in'] ?? false);
        $user->marketing_opt_in_at = $user->marketing_opt_in ? now() : null;
        $user->save();
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $request->user()->session_version);
        event(new Registered($user));
        app(CustomerJourney::class)->record('registered', $user, request: $request);

        return redirect()->route('verification.notice');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('onboarding');
        }

        return Inertia::render('Auth', ['mode' => 'verify', 'email' => $request->user()->email, 'status' => $request->session()->get('status')]);
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();
        app(CustomerJourney::class)->record('email_verified', $request->user(), request: $request);

        return redirect()->route('onboarding');
    }

    public function resend(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('status', 'A new verification link has been sent.');
    }

    public function forgotForm(Request $request): Response
    {
        return Inertia::render('Auth', ['mode' => 'forgot', 'status' => $request->session()->get('status')]);
    }

    public function forgot(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Password::sendResetLink([...$data, 'is_active' => true]);

        return back()->with('status', 'If an active account uses this email, a password reset link has been sent.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth', ['mode' => 'reset', 'token' => $token, 'email' => $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);
        $status = Password::reset([...$data, 'is_active' => true], function (User $user, string $password): void {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->session_version++;
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PasswordReset) {
            return back()->withErrors(['email' => __($status)]);
        }

        return redirect()->route('login')->with('status', 'Your password has been reset. Sign in to continue.');
    }

    public function onboarding(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->onboarding_required) {
            return redirect()->route(app(WorkspaceAccess::class)->landingRoute($request->user()));
        }

        return Inertia::render('Auth', ['mode' => 'workspace']);
    }

    public function complete(Request $request): RedirectResponse
    {
        $data = $request->validate(['workspace_name' => ['required', 'string', 'max:100']]);
        DB::transaction(function () use ($request, $data): void {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (! $user->onboarding_required) {
                return;
            }
            abort_unless($user->isOwner(), 403);
            $user->workspace_name = $data['workspace_name'];
            $user->onboarding_required = false;
            $user->save();
            StudioState::firstOrCreate(['user_id' => $user->id], [
                'output_token' => Str::random(64),
                'branding' => ['name' => $data['workspace_name'], 'background' => '#0f2b6a', 'foreground' => '#FFFFFF', 'accent' => '#9db202', 'logo_id' => null],
            ]);
        });

        $request->user()->refresh();
        app(CustomerJourney::class)->record('onboarding_completed', $request->user(), request: $request);

        return redirect()->route(app(WorkspaceAccess::class)->landingRoute($request->user()));
    }
}
