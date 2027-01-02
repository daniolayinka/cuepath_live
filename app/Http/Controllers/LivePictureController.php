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
        $d = $this->input($request) + $request->validate(['audio_enabled' => 'sometimes|boolean']);
        $credentials = DB::transaction(function () use ($request, $owner, $transport, $d) {
            $s = $owner->locked($d['client_id'], $d['generation']);
            $input = LiveInput::where('user_id', $request->user()->workspaceId())->findOrFail($d['input_id']);
            abort_unless(in_array($d['input_id'], $s->prepared_inputs ?? [], true), 409, 'Connect and preview this source before sending it Live.');
            $transport->create($s, $d['input_id']);

            return $transport->credentials($s, $d['input_id'], true, $input->type === 'vdo' || ($d['audio_enabled'] ?? false));
        });

        return response()->json($credentials)->header('Cache-Control', 'no-store, private');
    }

    public function take(Request $request, StudioInputOwnership $owner, StudioPictureTransport $transport)
    {
        $d = $this->input($request) + $request->validate(['fit' => 'sometimes|in:contain,cover', 'audio_enabled' => 'sometimes|boolean', 'source_audio_muted' => 'sometimes|boolean']);
        $previous = null;
        $state = DB::transaction(function () use ($request, $owner, $transport, $d, &$previous) {
            $state = StudioState::forUser(lock: true);
            $s = $owner->locked($d['client_id'], $d['generation']);
            $input = LiveInput::where('user_id', $request->user()->workspaceId())->findOrFail($d['input_id']);
            abort_unless(in_array($input->id, $s->prepared_inputs ?? [], true) && $transport->verify($s, $input->id), 409, 'The prepared picture has not reached output delivery. Current Live stays unchanged.');
            if (($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) !== $input->id) {
                $previous = [clone $s, $state->background['id']];
            }
            $audioAvailable = $d['audio_enabled'] ?? false;
            $state->background = ['id' => $input->id, 'title' => $input->name, 'kind' => 'live_input', 'source' => 'live_input', 'playback_id' => (string) Str::uuid(), 'input_generation' => $s->generation, 'fit' => $d['fit'] ?? 'contain', 'hidden' => false, 'audio_available' => $audioAvailable, 'source_audio_muted' => $d['source_audio_muted'] ?? true, 'muted' => ! $audioAvailable, 'volume' => 1, 'status' => 'live', 'confirmed_at' => now()->getTimestampMs()];
            $state->prepared_media = null;
            $state->openOutputsForLive();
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

    public function recover(Request $request, StudioInputOwnership $owner, StudioPictureTransport $transport)
    {
        $d = $this->input($request) + $request->validate(['playback_id' => 'required|uuid']);
        $state = DB::transaction(function () use ($d, $owner, $transport) {
            $state = StudioState::forUser(lock: true);
            $session = $owner->locked($d['client_id'], $d['generation']);
            $background = $state->background;
            abort_unless(($background['kind'] ?? null) === 'live_input'
                && $background['id'] === $d['input_id'] && $background['playback_id'] === $d['playback_id']
                && $background['input_generation'] === $session->generation && $background['status'] === 'interrupted'
                && in_array($d['input_id'], $session->prepared_inputs ?? [], true), 409, 'The on-air source has changed.');
            abort_unless($transport->verify($session, $d['input_id']), 409, 'Waiting for picture delivery.');
            $state->background = [...$background, 'status' => 'live', 'confirmed_at' => now()->getTimestampMs()];
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function interrupted(Request $request, StudioInputOwnership $owner)
    {
        $d = $this->input($request) + $request->validate(['playback_id' => 'sometimes|uuid']);
        $state = DB::transaction(function () use ($owner, $d) {
            $s = $owner->locked($d['client_id'], $d['generation']);
            $state = StudioState::forUser(lock: true);
            if (($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) === $d['input_id'] && ($state->background['input_generation'] ?? null) === $s->generation && (! isset($d['playback_id']) || $state->background['playback_id'] === $d['playback_id'])) {
                $state->background = [...$state->background, 'status' => 'interrupted', 'confirmed_at' => now()->getTimestampMs()];
                $state->revision++;
                $state->save();
            }

            return $state;
        });

        return $this->changed($state);
    }

    public function settings(Request $request)
    {
        $d = $request->validate(['input_id' => 'required|uuid', 'playback_id' => 'required|uuid', 'hidden' => 'sometimes|boolean', 'source_audio_muted' => 'sometimes|boolean', 'fit' => 'sometimes|in:contain,cover']);
        $state = DB::transaction(function () use ($request, $d) {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'live_inputs');
            $state = StudioState::forUser(lock: true);
            abort_unless(($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) === $d['input_id'] && ($state->background['playback_id'] ?? null) === $d['playback_id'], 409, 'Live picture changed. Refresh its controls.');
            if (array_key_exists('source_audio_muted', $d)) {
                abort_unless(LiveInput::where('user_id', $state->user_id)->whereKey($d['input_id'])->exists(), 422, 'Live input unavailable.');
            }
            $state->background = [...$state->background, ...array_intersect_key($d, array_flip(['fit', 'hidden', 'source_audio_muted']))];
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
        $access = app(WorkspaceAccess::class);
        abort_unless($user && $access->allows($user, 'live_inputs') && ($user->isOwner() || $access->allows($user, 'team')), 403);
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
