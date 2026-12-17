<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\LiveInput;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\Models\User;
use App\StudioInputOwnership;
use App\StudioPictureTransport;
use App\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LivePictureController extends Controller
{
    private function input(Request $request): array
    {
        return $request->validate(['client_id' => 'required|uuid', 'generation' => 'required|uuid', 'input_id' => 'required|uuid']);
    }

    public function begin(Request $request, StudioInputOwnership $owner, StudioPictureTransport $transport)
    {
        $d = $this->input($request);
        $credentials = DB::transaction(function () use ($request, $owner, $transport, $d) {
            $s = $owner->locked($d['client_id'], $d['generation']);
            LiveInput::where('user_id', $request->user()->workspaceId())->findOrFail($d['input_id']);
            abort_unless(in_array($d['input_id'], $s->prepared_inputs ?? [], true), 409, 'Connect and preview this source before sending it Live.');
            $transport->create($s, $d['input_id']);

            return $transport->credentials($s, $d['input_id'], true);
        });

        return response()->json($credentials)->header('Cache-Control', 'no-store, private');
    }

    public function take(Request $request, StudioInputOwnership $owner, StudioPictureTransport $transport)
    {
        $d = $this->input($request) + $request->validate(['fit' => 'sometimes|in:contain,cover', 'audio_enabled' => 'sometimes|boolean']);
        $previous = null;
        $state = DB::transaction(function () use ($request, $owner, $transport, $d, &$previous) {
            $state = StudioState::forUser(lock: true);
            $s = $owner->locked($d['client_id'], $d['generation']);
            $input = LiveInput::where('user_id', $request->user()->workspaceId())->findOrFail($d['input_id']);
            abort_unless(in_array($input->id, $s->prepared_inputs ?? [], true) && $transport->verify($s, $input->id), 409, 'The prepared picture has not reached output delivery. Current Live stays unchanged.');
            if (($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) !== $input->id) {
                $previous = [clone $s, $state->background['id']];
            }
            $state->background = ['id' => $input->id, 'title' => $input->name, 'kind' => 'live_input', 'source' => 'live_input', 'playback_id' => (string) Str::uuid(), 'input_generation' => $s->generation, 'fit' => $d['fit'] ?? 'contain', 'hidden' => false, 'audio_available' => (bool) ($d['audio_enabled'] ?? false), 'muted' => ! ($d['audio_enabled'] ?? false), 'volume' => 1, 'status' => 'live'];
            $state->prepared_media = null;
            $state->revision++;
            $state->save();
            $s->update(['live_input_id' => $input->id]);

            return $state;
        });

        $response = $this->changed($state);
        if ($previous) {
            try {
                $transport->revoke($previous[0], $previous[1]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $response;
    }

    public function interrupted(Request $request, StudioInputOwnership $owner)
    {
        $d = $this->input($request);
        $state = DB::transaction(function () use ($owner, $d) {
            $s = $owner->locked($d['client_id'], $d['generation']);
            $state = StudioState::forUser(lock: true);
            if (($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) === $d['input_id'] && ($state->background['input_generation'] ?? null) === $s->generation) {
                $state->background = [...$state->background, 'status' => 'interrupted'];
                $state->revision++;
                $state->save();
            }

            return $state;
        });

        return $this->changed($state);
    }

    public function settings(Request $request)
    {
        $d = $request->validate(['input_id' => 'required|uuid', 'playback_id' => 'required|uuid', 'hidden' => 'sometimes|boolean', 'fit' => 'sometimes|in:contain,cover']);
        $state = DB::transaction(function () use ($request, $d) {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'video');
            $state = StudioState::forUser(lock: true);
            abort_unless(($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) === $d['input_id'] && ($state->background['playback_id'] ?? null) === $d['playback_id'], 409, 'Live picture changed. Refresh its controls.');
            $state->background = [...$state->background, ...array_intersect_key($d, array_flip(['fit', 'hidden']))];
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function output(string $token, StudioPictureTransport $transport)
    {
        return $this->subscriber(StudioState::where('output_token', $token)->firstOrFail(), $transport);
    }

    private function subscriber(StudioState $state, StudioPictureTransport $transport)
    {
        $user = User::find($state->user_id);
        abort_unless($user && $user->is_active && app(WorkspaceAccess::class)->owner($user)?->is_active && app(WorkspaceAccess::class)->allows($user, 'video'), 403);
        $bg = $state->background;
        abort_unless(($bg['kind'] ?? null) === 'live_input' && ($bg['status'] ?? null) === 'live', 410);
        $s = StudioInputSession::where('studio_state_id', $state->id)->where('generation', $bg['input_generation'])->where('live_input_id', $bg['id'])->first();
        abort_unless($s && $s->lease_expires_at?->isFuture(), 410, 'Live picture source disconnected.');

        return response()->json($transport->credentials($s, $bg['id'], false))->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    private function changed(StudioState $state)
    {
        $payload = $state->livePayload();
        try {
            event(new LiveStateChanged($state->output_token, $payload));
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json($payload);
    }
}
