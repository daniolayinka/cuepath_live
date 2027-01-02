<?php

namespace App\Http\Controllers;

use App\CustomerJourney;
use App\Models\User;
use App\StaffAccess;
use App\WorkspaceAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret')) && filled(config('services.google.redirect'));
    }

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);
        $callback = parse_url(config('services.google.redirect'));
        if (config('app.env') === 'local' && is_array($callback) && in_array($callback['host'] ?? '', ['localhost', '127.0.0.1'], true) && in_array($callback['scheme'] ?? '', ['http', 'https'], true)) {
            $origin = $callback['scheme'].'://'.$callback['host'].(isset($callback['port']) ? ':'.$callback['port'] : '');
            if ($request->getSchemeAndHttpHost() !== $origin) {
                return redirect()->away($origin.'/auth/google');
            }
        }
        $state = Str::random(64);
        $verifier = Str::random(96);
        $request->session()->put('google_oauth', ['state' => $state, 'verifier' => $verifier, 'created_at' => now()->timestamp]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);
        $pending = $request->session()->pull('google_oauth');
        if (! is_array($pending) || ! is_string($request->query('state')) || ! hash_equals($pending['state'], $request->query('state')) || now()->timestamp - $pending['created_at'] > 600) {
            return $this->failed('The Google sign-in session expired. Please try again.');
        }
        if ($request->query('error') || ! is_string($request->query('code'))) {
            return $this->failed('Google sign-in was cancelled. You can try again or use email.');
        }
        try {
            $token = Http::asForm()->acceptJson()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.redirect'),
                'grant_type' => 'authorization_code',
                'code' => $request->query('code'),
                'code_verifier' => $pending['verifier'],
            ])->throw()->json('access_token');
            if (! is_string($token) || $token === '') {
                return $this->failed('Google sign-in could not be completed. Please try again.');
            }
            $profile = Http::withToken($token)->acceptJson()->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
        } catch (Throwable) {
            return $this->failed('Google sign-in is temporarily unavailable. Please try again or use email.');
        }
        if (! is_array($profile) || ! is_string($profile['sub'] ?? null) || strlen($profile['sub']) > 255 || empty($profile['sub']) || ($profile['email_verified'] ?? false) !== true || ! filter_var($profile['email'] ?? null, FILTER_VALIDATE_EMAIL) || strlen($profile['email']) > 255) {
            return $this->failed('Google did not provide a verified email address. Please use email signup.');
        }
        $user = User::where('google_id', $profile['sub'])->first();
        if (! $user) {
            $email = Str::lower($profile['email']);
            if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
                return $this->failed('This email already has an account. Sign in with your email and password; use Forgot password if needed.');
            }
            $user = new User(['name' => Str::limit(is_string($profile['name'] ?? null) ? $profile['name'] : 'Your name', 100, ''), 'email' => $email, 'password' => Str::random(64)]);
            $user->google_id = $profile['sub'];
            $user->trial_eligible = config('billing.trial_signups');
            $user->onboarding_required = true;
            $authoritative = Str::endsWith($email, '@gmail.com') || filled($profile['hd'] ?? null);
            $user->email_verified_at = $authoritative ? now() : null;
            try {
                $user->save();
            } catch (UniqueConstraintViolationException) {
                return $this->failed('An account was just created with this email. Please sign in again.');
            }
        }
        if (! $user->is_active) {
            return $this->failed('This account is inactive. Contact your workspace owner.');
        }
        $picture = $profile['picture'] ?? null;
        $user->google_photo_url = is_string($picture) && filter_var($picture, FILTER_VALIDATE_URL)
            && parse_url($picture, PHP_URL_SCHEME) === 'https' ? $picture : null;
        if ($user->isDirty('google_photo_url')) {
            $user->save();
        }
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_version', (int) $request->user()->session_version);
        if ($user->wasRecentlyCreated) {
            app(CustomerJourney::class)->record('registered', $user, request: $request);
            if ($user->hasVerifiedEmail()) {
                app(CustomerJourney::class)->record('email_verified', $user, request: $request);
            }
        }
        if ($user->onboarding_required && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();

            return redirect()->route('verification.notice');
        }

        if (! $user->onboarding_required && $request->session()->get('url.intended') === route('billing')) {
            return redirect()->intended(route('billing'));
        }

        return redirect()->route(StaffAccess::allows($user, 'admin.access') ? 'admin.index' : ($user->onboarding_required ? 'onboarding' : app(WorkspaceAccess::class)->landingRoute($user)));
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['google' => $message]);
    }
}
