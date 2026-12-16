<?php

namespace App\Console\Commands;

use App\Events\LiveStateChanged;
use App\Models\StudioAudioSession;
use App\Models\StudioState;
use App\StudioAudioTransport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileStudioAudio extends Command
{
    protected $signature = 'studio-audio:reconcile';

    protected $description = 'Revoke expired Main audio publishers without changing the current Programme picture';

    public function handle(StudioAudioTransport $transport): int
    {
        foreach (StudioAudioSession::whereNotNull('client_id')->where('expires_at', '<=', now())->get() as $expired) {
            DB::transaction(function () use ($expired, $transport) {
                $state = StudioState::lockForUpdate()->find($expired->studio_state_id);
                $session = StudioAudioSession::lockForUpdate()->find($expired->id);
                if (! $state || ! $session || $session->generation !== $expired->generation || $session->expires_at?->isFuture()) {
                    return;
                }
                $session->update(['active' => false]);
                $state->increment('revision');
                event(new LiveStateChanged($state->output_token, $state->fresh()->livePayload()));
                $transport->revoke($session);
                $session->update(['client_id' => null, 'expires_at' => null]);
            });
        }

        return self::SUCCESS;
    }
}
