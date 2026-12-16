<?php

namespace App\Console\Commands;

use App\Events\LiveStateChanged;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\StudioPictureTransport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileLivePictures extends Command
{
    protected $signature = 'live-inputs:reconcile';

    protected $description = 'Revoke expired live picture publishers without touching Main audio';

    public function handle(StudioPictureTransport $transport): int
    {
        foreach (StudioInputSession::whereNotNull('client_id')->where('lease_expires_at', '<=', now())->get() as $expired) {
            DB::transaction(function () use ($expired, $transport) {
                $state = StudioState::lockForUpdate()->find($expired->studio_state_id);
                $s = StudioInputSession::lockForUpdate()->find($expired->id);
                if (! $s || $s->generation !== $expired->generation || $s->lease_expires_at?->isFuture()) {
                    return;
                }foreach ($s->prepared_inputs ?? [] as $id) {
                    $transport->revoke($s, $id);
                }$s->update(['client_id' => null, 'prepared_inputs' => []]);
                if ($state && ($state->background['kind'] ?? null) === 'live_input' && ($state->background['input_generation'] ?? null) === $s->generation) {
                    $state->background = [...$state->background, 'status' => 'interrupted'];
                    $state->revision++;
                    $state->save();
                    event(new LiveStateChanged($state->output_token, $state->livePayload()));
                }
            });
        }

        return self::SUCCESS;
    }
}
