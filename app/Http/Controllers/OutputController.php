<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class OutputController extends Controller
{
    public function show(string $token): Response
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();

        return Inertia::render('Output', ['token' => $token, 'initial' => $state->livePayload(), 'settings' => self::reverbSettings()]);
    }

    public function state(string $token): JsonResponse
    {
        return response()->json([...StudioState::where('output_token', $token)->firstOrFail()->livePayload(), 'server_time' => (int) round(microtime(true) * 1000)])->header('Cache-Control', 'no-store, private');
    }

    public static function reverbSettings(): array
    {
        return ['key' => config('broadcasting.connections.reverb.key'), 'host' => config('broadcasting.connections.reverb.options.host'), 'port' => config('broadcasting.connections.reverb.options.port'), 'scheme' => config('broadcasting.connections.reverb.options.scheme')];
    }
}
