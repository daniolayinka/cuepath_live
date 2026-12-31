<?php

namespace App\Http\Controllers;

use App\WorkspaceAccess;
use App\YouTubeChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class YouTubeConnectionController extends Controller
{
    public function connect(Request $request, WorkspaceAccess $access): RedirectResponse
    {
        $access->requireFeature($request->user(), 'live_inputs');
        abort_unless(config('services.google.client_id') && config('services.google.client_secret'), 503, 'Google channel connection needs setup.');
        $state = Str::random(64);
        $verifier = Str::random(96);
        $request->session()->put('youtube_oauth', ['state' => $state, 'verifier' => $verifier, 'user' => $request->user()->id, 'expires' => now()->addMinutes(10)->timestamp]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'), 'redirect_uri' => route('youtube.callback'),
            'scope' => 'https://www.googleapis.com/auth/youtube.force-ssl', 'response_type' => 'code',
            'access_type' => 'offline', 'prompt' => 'select_account consent', 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]));
    }

    public function callback(Request $request, WorkspaceAccess $access, YouTubeChannel $youtube): Response
    {
        $access->requireFeature($request->user(), 'live_inputs');
        $pending = $request->session()->pull('youtube_oauth');
        abort_unless($pending && $pending['user'] === $request->user()->id && $pending['expires'] >= now()->timestamp && is_string($request->query('state')) && hash_equals($pending['state'], $request->query('state')), 403, 'Channel connection expired. Return to Studio and connect again.');
        if (! $request->filled('code') || $request->query('error')) {
            return response('Channel connection cancelled. Return to CuePath Studio.');
        }
        $tokens = $youtube->token(['grant_type' => 'authorization_code', 'code' => $request->query('code'), 'code_verifier' => $pending['verifier'], 'redirect_uri' => route('youtube.callback')]);
        abort_unless(filled($tokens['refresh_token'] ?? null), 422, 'Reconnect your YouTube channel and allow CuePath access.');
        $name = $youtube->identify($tokens['access_token']);
        $request->user()->forceFill(['youtube_connection' => ['name' => $name, 'refresh_token' => $tokens['refresh_token']]])->save();

        return response('YouTube channel connected. Close this tab and return to CuePath Studio.')->header('Cache-Control', 'no-store');
    }
}
