<?php

namespace App\Http\Controllers;

use App\Models\StudioState;
use App\ProgrammeBuffer;
use App\ProgrammeLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OutputController extends Controller
{
    public function alias(string $programmeAlias, Request $request, ProgrammeBuffer $buffer): Response
    {
        $state = StudioState::where('programme_alias', $programmeAlias)->firstOrFail();
        abort_unless($state->alias_generation === hash('sha256', $state->output_token), 404);

        return $this->show($state->output_token, $request, $buffer);
    }

    public function show(string $token, Request $request, ProgrammeBuffer $buffer): Response
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();

        if ($request->routeIs('output') && $request->hasValidRelativeSignature()) {
            $request->session()->put('programme_renderer', $token);
        }
        $closed = ProgrammeLink::closed($state) && $request->session()->get('programme_renderer') !== $token;
        $useBuffer = $request->query('renderer') !== '1'
            && $request->query('delivery') !== 'immediate'
            && $buffer->enabled();

        return Inertia::render('Output', [
            'token' => $token,
            'initial' => $closed ? null : $state->livePayload(),
            'autoBuffer' => $useBuffer,
            'initialBuffer' => $useBuffer && ! $closed ? $buffer->status($state) : null,
            'settings' => self::reverbSettings(),
        ]);
    }

    public function state(string $token, Request $request, ProgrammeBuffer $buffer): JsonResponse
    {
        $state = $request->attributes->get('receiver_state') ?? StudioState::where('output_token', $token)->firstOrFail();
        $visible = $state->livePayload();
        $sameAccess = ! config('billing.enforce') || $request->query('entitlement') === ($visible['entitlement'] ?? null);
        // A camera entitlement can expire before the scheduled session cleanup advances the revision.
        $hiddenCamera = ($state->background['kind'] ?? null) === 'live_input' && empty($visible['background']);
        $payload = ! $hiddenCamera && $sameAccess && $request->has('revision') && (string) $request->query('revision') === (string) $state->revision
            ? ['unchanged' => true, 'revision' => $state->revision]
            : $visible;

        if ($request->session()->get('programme_renderer') !== $token) {
            $payload['output_closing_at'] = $state->output_closing_at > now()->getTimestampMs() ? (int) $state->output_closing_at : null;
        }
        if ($request->boolean('studio_monitor') && $request->user()?->id === $state->user_id) {
            $payload['audience_closed'] = ProgrammeLink::closed($state);
        }
        if ($request->boolean('buffer')) {
            $payload['programme_buffer'] = $buffer->status($state);
        }

        return response()->json([...$payload, 'server_time' => (int) round(microtime(true) * 1000)])->header('Cache-Control', 'no-store, private');
    }

    public static function reverbSettings(): array
    {
        return ['key' => config('broadcasting.connections.reverb.key'), 'host' => config('broadcasting.connections.reverb.options.host'), 'port' => config('broadcasting.connections.reverb.options.port'), 'scheme' => config('broadcasting.connections.reverb.options.scheme')];
    }
}
