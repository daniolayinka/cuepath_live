<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OutputController extends Controller
{
    public function show(string $token): Response
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();

        return Inertia::render('Output', ['token' => $token, 'initial' => $state->livePayload(), 'settings' => self::reverbSettings()]);
    }

    public function state(string $token, Request $request): JsonResponse
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();
        $visible = $state->livePayload();
        $sameAccess = ! config('billing.enforce') || $request->query('entitlement') === ($visible['entitlement'] ?? null);
        $payload = $sameAccess && $request->has('revision') && (string) $request->query('revision') === (string) $state->revision
            ? ['unchanged' => true, 'revision' => $state->revision]
            : $visible;

        return response()->json([...$payload, 'server_time' => (int) round(microtime(true) * 1000)])->header('Cache-Control', 'no-store, private');
    }

    public static function reverbSettings(): array
    {
        return ['key' => config('broadcasting.connections.reverb.key'), 'host' => config('broadcasting.connections.reverb.options.host'), 'port' => config('broadcasting.connections.reverb.options.port'), 'scheme' => config('broadcasting.connections.reverb.options.scheme')];
    }
}
