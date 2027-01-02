<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\LiveInput;
use App\Models\StudioAudioSession;
use App\Models\StudioState;
use App\Models\User;
use App\StudioAudioTransport;
use App\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudioAudioController extends Controller
{
    private function access(Request $request): void
    {
        abort_unless(config('studio-audio.enabled'), 404);
        abort_unless($request->user()->is_active && app(WorkspaceAccess::class)->owner($request->user())?->is_active, 403);
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'video');
    }

    public function settings(Request $request)
    {
        $this->access($request);
        $data = $request->validate([
            'projector_sent' => 'sometimes|boolean',
            'main_sent' => 'sometimes|boolean', 'main_muted' => 'sometimes|boolean', 'main_gain' => 'sometimes|numeric|between:0,1',
            'live_input_playback' => 'sometimes|required|uuid',
            'clip_muted' => 'sometimes|boolean', 'clip_gain' => 'sometimes|numeric|between:0,1',
            'programme_muted' => 'sometimes|boolean', 'programme_gain' => 'sometimes|numeric|between:0,1',
            'duck_level' => 'sometimes|numeric|between:0,0.99', 'restore_main' => 'sometimes|boolean',
        ]);
        $state = DB::transaction(function () use ($request, $data) {
            $state = StudioState::forUser($request->user(), true);
            $audio = $state->audio ?? [];
            $background = $state->background;
            if (isset($data['live_input_playback'])) {
                app(WorkspaceAccess::class)->requireFeature($request->user(), 'live_inputs');
                abort_unless(($background['kind'] ?? null) === 'live_input' && ($background['playback_id'] ?? null) === $data['live_input_playback'], 409, 'Live input changed. Review the selected source.');
                abort_unless(isset($data['clip_muted']) && LiveInput::where('user_id', $request->user()->workspaceId())->whereKey($background['id'])->exists(), 422, 'Live input unavailable.');
                $background['source_audio_muted'] = (bool) $data['clip_muted'];
                $background['muted'] = false;
                unset($data['live_input_playback'], $data['clip_muted']);
            }
            foreach ($data as $key => $value) {
                if (in_array($key, ['clip_muted', 'clip_gain'])) {
                    abort_unless(in_array($background['kind'] ?? null, ['video', 'live_input'], true), 422, 'No clip is Live.');
                    $background[$key === 'clip_muted' ? 'muted' : 'volume'] = $value;
                } elseif ($key === 'restore_main') {
                    $audio['restore_for'] = $value ? ($background['playback_id'] ?? null) : null;
                } else {
                    $audio[$key] = $value;
                }
            }
            $state->audio = $audio;
            $state->background = $background;
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function start(Request $request, StudioAudioTransport $transport)
    {
        $this->access($request);
        abort_unless($transport->configured(), 503, 'Main audio delivery is not configured. Clip controls remain available.');
        $data = $request->validate(['client_id' => 'required|uuid', 'takeover' => 'sometimes|boolean']);
        [$state, $session] = DB::transaction(function () use ($request, $data, $transport) {
            $state = StudioState::forUser($request->user(), true);
            $session = StudioAudioSession::firstOrCreate(['studio_state_id' => $state->id], ['generation' => (string) Str::uuid()]);
            abort_if($session->client_id && $session->client_id !== $data['client_id'] && $session->expires_at?->isFuture() && ! ($data['takeover'] ?? false), 409, 'Another Studio tab owns Main audio. Choose Take over Main to replace it.');
            if ($session->client_id) {
                $transport->revoke($session);
            }
            $session->fill(['client_id' => $data['client_id'], 'generation' => (string) Str::uuid(), 'active' => false, 'expires_at' => now()->addSeconds(config('studio-audio.lease_seconds'))])->save();
            $transport->create($session);
            $state->audio = array_merge($state->audio ?? [], ['main_generation' => $session->generation, 'clip_sequence' => 0, 'clip_status' => 'connecting']);
            $state->revision++;
            $state->save();

            return [$state, $session];
        });
        $this->changed($state);

        return response()->json(['generation' => $session->generation, 'expires_at' => $session->expires_at->getTimestampMs(), 'credentials' => $transport->credentials($session, true), 'live' => $state->livePayload()])->header('Cache-Control', 'no-store');
    }

    public function confirm(Request $request, StudioAudioTransport $transport)
    {
        $this->access($request);
        $data = $this->leaseInput($request);
        $state = DB::transaction(function () use ($request, $data, $transport) {
            [$state, $session] = $this->locked($request, $data);
            abort_unless($transport->verify($session), 409, 'Main audio has not reached the delivery service.');
            $session->update(['active' => true, 'expires_at' => now()->addSeconds(config('studio-audio.lease_seconds'))]);
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function heartbeat(Request $request)
    {
        return $this->observe($request, true);
    }

    public function observe(Request $request, bool $heartbeat = false)
    {
        $this->access($request);
        $data = $this->leaseInput($request) + $request->validate(['playback_id' => 'nullable|string|max:100', 'status' => 'nullable|in:playing,paused,ended,unavailable', 'observation_sequence' => 'nullable|integer|min:1']);
        $state = DB::transaction(function () use ($request, $data, $heartbeat) {
            [$state, $session] = $this->locked($request, $data);
            abort_unless($session->active, 409, 'Connect Main before reporting playback.');
            if ($heartbeat) {
                $session->update(['expires_at' => now()->addSeconds(config('studio-audio.lease_seconds'))]);
            }
            if (! empty($data['playback_id']) && ! empty($data['status']) && ($state->background['playback_id'] ?? null) === $data['playback_id'] && (! isset($data['observation_sequence']) || $data['observation_sequence'] > ($state->audio['clip_sequence'] ?? 0))) {
                $state->audio = array_merge($state->audio ?? [], ['clip_playback_id' => $data['playback_id'], 'clip_status' => $data['status'], 'clip_sequence' => $data['observation_sequence'] ?? ($state->audio['clip_sequence'] ?? 0)]);
            }
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function stop(Request $request, StudioAudioTransport $transport)
    {
        $this->access($request);
        $data = $this->leaseInput($request);
        [$state, $session] = DB::transaction(function () use ($request, $data) {
            [$state, $session] = $this->locked($request, $data, false);
            $session->update(['active' => false, 'expires_at' => now()]);
            $state->revision++;
            $state->save();

            return [$state, $session];
        });
        $response = $this->changed($state);
        $transport->revoke($session);
        StudioAudioSession::whereKey($session->id)->where('generation', $data['generation'])->update(['client_id' => null, 'expires_at' => null]);

        return $response;
    }

    public function output(string $token, StudioAudioTransport $transport)
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();

        return $this->subscriber($state, $transport);
    }

    private function subscriber(StudioState $state, StudioAudioTransport $transport)
    {
        $user = User::find($state->user_id);
        abort_unless($user && $user->is_active && app(WorkspaceAccess::class)->owner($user)?->is_active && app(WorkspaceAccess::class)->allows($user, 'video'), 403);
        $session = StudioAudioSession::where('studio_state_id', $state->id)->where('generation', $state->audio['main_generation'] ?? '')->first();
        abort_unless($session && $session->active && $session->expires_at?->isFuture(), 410, 'Main audio is disconnected.');

        return response()->json($transport->credentials($session, false))->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function leaseInput(Request $request): array
    {
        return $request->validate(['client_id' => 'required|uuid', 'generation' => 'required|uuid']);
    }

    private function locked(Request $request, array $data, bool $future = true): array
    {
        $state = StudioState::forUser($request->user(), true);
        $session = StudioAudioSession::where('studio_state_id', $state->id)->lockForUpdate()->first();
        abort_unless($session && $session->client_id === $data['client_id'] && $session->generation === $data['generation'] && (! $future || $session->expires_at?->isFuture()), 409, 'Main audio ownership expired or moved to another tab. Reconnect explicitly.');

        return [$state, $session];
    }

    private function changed(StudioState $state)
    {
        $payload = $state->livePayload();
        try {
            broadcast(new LiveStateChanged($state->output_token, $payload));
        } catch (\Throwable $error) {
            report($error);
        }

        return response()->json($payload);
    }
}
