<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\Models\User;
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
            return redirect()->route('studio');
        }

        return Inertia::render('Auth', ['setup' => ! User::exists()]);
    }

    public function setup(Request $request): RedirectResponse
    {
        abort_if(User::exists(), 403, 'The studio already has an owner.');
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:255'], 'password' => ['required', 'confirmed', Password::min(12)]]);
        $user = Cache::lock('studio-first-owner', 10)->block(5, function () use ($data) {
            return DB::transaction(function () use ($data) {
                abort_if(User::exists(), 403);
                $user = User::create($data);
                StudioState::create(['id' => 1, 'user_id' => $user->id, 'output_token' => Str::random(64), 'branding' => StudioState::defaultBranding()]);

                return $user;
            });
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('studio');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt([...$credentials, 'is_active' => true], false)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('studio'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
