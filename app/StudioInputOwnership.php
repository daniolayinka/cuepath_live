<?php

namespace App;

use App\Models\StudioInputSession;
use App\Models\StudioState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Capture ownership is generation-scoped; provider grants/revocation use the same generation.
class StudioInputOwnership
{
    public function acquire(string $client, bool $takeover): StudioInputSession
    {
        return DB::transaction(function () use ($client, $takeover) {
            $state = StudioState::forUser(lock: true);
            $session = StudioInputSession::firstOrCreate(['studio_state_id' => $state->id], ['generation' => (string) Str::uuid(), 'prepared_inputs' => []]);
            $session = StudioInputSession::lockForUpdate()->findOrFail($session->id);
            $active = $session->client_id && $session->lease_expires_at?->isFuture();
            abort_if($active && $session->client_id !== $client && ! $takeover, 409, 'Another Studio tab owns capture. Take over explicitly to continue.');
            // Keep an on-air source protected until the operator stops/replaces it.
            abort_if($session->live_input_id && (! $active || $session->client_id !== $client), 409, 'Stop or replace the Live input before changing capture ownership.');
            if (! $active || $session->client_id !== $client) {
                foreach ($session->prepared_inputs ?? [] as $id) {
                    app(StudioPictureTransport::class)->revoke($session, $id);
                }
                $session->generation = (string) Str::uuid();
                $session->prepared_inputs = [];
            }
            $session->client_id = $client;
            $session->lease_expires_at = now()->addSeconds(config('live-inputs.lease_seconds'));
            $session->save();

            return $session;
        });
    }

    public function locked(string $client, string $generation): StudioInputSession
    {
        $state = StudioState::forUser(lock: true);
        $session = StudioInputSession::where('studio_state_id', $state->id)->lockForUpdate()->first();
        abort_unless($session && $session->client_id === $client && $session->generation === $generation && $session->lease_expires_at?->isFuture(), 409, 'Capture ownership expired or changed. Reconnect explicitly; no fallback device was selected.');

        return $session;
    }
}
