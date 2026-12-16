<?php

namespace App\Http\Controllers;

use App\ConnectAccess;
use App\Models\User;
use App\Notifications\ConnectPasswordReset;
use App\Notifications\ConnectVerification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ConnectAuthController extends Controller
{
    private function destination(Request $request, bool $consume = false): string
    {
        $path = $consume ? $request->session()->pull('connect.destination', '/connect') : $request->session()->get('connect.destination', '/connect');

        return is_string($path) && preg_match('~^/connect(?:/communities/[a-z0-9-]+|/meetings/[0-9]+)?$~D', $path) ? $path : '/connect';
    }

    public function show(Request $request): Response|RedirectResponse
    {
        app(ConnectAccess::class)->enabled();
        if ($request->filled('next')) {
            $next = $request->query('next');
            if (is_string($next) && preg_match('~^/connect(?:/communities/[a-z0-9-]+|/meetings/[0-9]+)?$~D', $next)) {
                $request->session()->put('connect.destination', $next);
            }
        }
        $mode = $request->routeIs('connect.register') ? 'register' : 'login';
        if ($request->user()) {
            return redirect($this->destination($request));
        }

        return Inertia::render('ConnectAuth', ['mode' => $mode, 'status' => $request->session()->get('status')]);
    }

    public function login(Request $request): RedirectResponse
    {
        app(ConnectAccess::class)->enabled();
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt([...$data, 'is_active' => true])) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $request->user()->session_version);
        if ($request->user()->onboarding_required && ! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('connect.verification.notice');
        }

        return redirect($this->destination($request, true));
    }

    public function register(Request $request): RedirectResponse
    {
        app(ConnectAccess::class)->enabled();
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)]]);
        $user = User::create($data);
        // Preserve studio onboarding for a later, explicit visit to Studio. No studio state is created here.
        $user->onboarding_required = true;
        $user->save();
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $user->session_version);
        $user->notify(new ConnectVerification);

        return redirect()->route('connect.verification.notice');
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect($this->destination($request, true));
        }

        return Inertia::render('ConnectAuth', ['mode' => 'verify', 'email' => $request->user()->email, 'status' => $request->session()->get('status')]);
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect($this->destination($request, true));
    }

    public function resend(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->notify(new ConnectVerification);
        }

        return back()->with('status', 'A verification email has been sent.');
    }

    public function forgotForm(): Response
    {
        return Inertia::render('ConnectAuth', ['mode' => 'forgot']);
    }

    public function forgot(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink(['email' => Str::lower(trim($data['email'])), 'is_active' => true], fn (User $user, string $token) => $user->notify(new ConnectPasswordReset($token)));

        return back()->with('status', 'If this email has an active account, a reset link has been sent.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('ConnectAuth', ['mode' => 'reset', 'token' => $token, 'email' => $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::min(12)]]);
        $data['email'] = Str::lower(trim($data['email']));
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

        return redirect()->route('connect.login')->with('status', 'Your password has been reset.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('connect.login');
    }
}
