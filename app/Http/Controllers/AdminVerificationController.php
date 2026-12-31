<?php

namespace App\Http\Controllers;

use App\AdminAudit;
use App\Notifications\AdminVerificationCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminVerificationController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('AdminVerification', [
            'email' => $request->user()->email,
            'status' => $request->session()->get('status'),
            'cooldowns' => [
                'send' => $this->retryAfter($request, 'admin-code-send'),
                'confirm' => $this->retryAfter($request, 'admin-code-confirm'),
            ],
            'urls' => ['send' => route('admin.verify.send'), 'verify' => route('admin.verify.confirm'), 'logout' => route('logout')],
        ]);
    }

    private function retryAfter(Request $request, string $name): int
    {
        $limit = RateLimiter::limiter($name)($request);
        // Laravel's named throttle middleware hashes the limiter name and its per-user key.
        $key = md5($name.$limit->key);

        return RateLimiter::tooManyAttempts($key, $limit->maxAttempts) ? RateLimiter::availableIn($key) : 0;
    }

    public function send(Request $request): RedirectResponse
    {
        $previous = $request->session()->pull('admin_challenge');
        if (is_string($previous)) {
            Cache::forget('admin-challenge:'.$request->user()->id.':'.$previous);
        }
        $challenge = Str::random(40);
        $code = (string) random_int(100000, 999999);
        $request->user()->notify(new AdminVerificationCode($code));
        Cache::put('admin-challenge:'.$request->user()->id.':'.$challenge, [
            'hash' => Hash::make($code),
            'version' => $request->user()->staff_access_version,
        ], now()->addMinutes(10));
        $request->session()->put('admin_challenge', $challenge);
        AdminAudit::record($request->user()->id, 'admin.verification.sent');

        return redirect()->route('admin.verify')->with('status', 'A verification code has been sent. It expires in 10 minutes.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        $challenge = $request->session()->get('admin_challenge');
        $key = 'admin-challenge:'.$request->user()->id.':'.(is_string($challenge) ? $challenge : '');
        Cache::lock($key.':lock', 10)->block(5, function () use ($request, $data, $key): void {
            $stored = Cache::get($key);
            if (! is_array($stored) || $stored['version'] !== $request->user()->staff_access_version || ! Hash::check($data['code'], $stored['hash'])) {
                AdminAudit::record($request->user()->id, 'admin.verification.confirm', result: 'denied');
                throw ValidationException::withMessages(['code' => 'This code is invalid or expired. Request a new code if needed.']);
            }
            Cache::forget($key);
        });
        $request->session()->forget('admin_challenge');
        $request->session()->regenerate();
        $request->session()->put('admin_verification', [
            'user_id' => $request->user()->id,
            'version' => $request->user()->staff_access_version,
            'verified_at' => now()->timestamp,
        ]);
        AdminAudit::record($request->user()->id, 'admin.verification.confirm');

        return redirect()->route('admin.index');
    }
}
