<?php

namespace App\Console\Commands;

use App\Events\LiveStateChanged;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\Models\User;
use App\StudioPictureTransport;
use App\WorkspaceAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReconcileLivePictures extends Command
{
    protected $signature = 'live-inputs:reconcile {--workspace= : Limit cleanup to one workspace}';

    protected $description = 'Revoke expired or ineligible live picture publishers without touching Main audio';

    public function handle(StudioPictureTransport $transport, WorkspaceAccess $access): int
    {
        $sessions = StudioInputSession::where(function ($query) {
            $query->whereNotNull('client_id')->orWhereNotNull('live_input_id');
        });
        if ($workspace = $this->option('workspace')) {
            $users = User::select('id')->whereKey($workspace)->orWhere('account_owner_id', $workspace);
            $sessions->whereIn('studio_state_id', StudioState::select('id')->whereIn('user_id', $users));
        }

        $failed = false;
        foreach ($sessions->lazyById(100) as $candidate) {
            try {
                DB::transaction(function () use ($candidate, $transport, $access, &$failed) {
                    $state = StudioState::lockForUpdate()->find($candidate->studio_state_id);
                    $session = StudioInputSession::lockForUpdate()->find($candidate->id);
                    if (! $state || ! $session || $session->generation !== $candidate->generation) {
                        return;
                    }
                    $user = User::find($state->user_id);
                    $allowed = $user && $access->allows($user, 'live_inputs') && ($user->isOwner() || $access->allows($user, 'team'));
                    if ($allowed && (! $session->client_id || $session->lease_expires_at?->isFuture())) {
                        return;
                    }
                    $inputs = array_unique(array_filter([...($session->prepared_inputs ?? []), $session->live_input_id]));
                    $pending = [];
                    foreach ($inputs as $id) {
                        try {
                            $transport->revoke($session, $id);
                        } catch (\Throwable $error) {
                            report($error);
                            $pending[] = $id;
                            $failed = true;
                        }
                    }
                    $generation = $session->generation;
                    // Keep the old provider room identifiers for retry, with no usable lease.
                    $session->client_id = $pending ? $session->client_id ?? (string) Str::uuid() : null;
                    $session->prepared_inputs = $pending;
                    if ($pending) {
                        $session->lease_expires_at = now();
                    }
                    if (! $allowed) {
                        $session->live_input_id = null;
                        if (! $pending) {
                            $session->generation = (string) Str::uuid();
                            $session->lease_expires_at = null;
                        }
                    }
                    $session->save();
                    if (($state->background['kind'] ?? null) === 'live_input' && ($state->background['input_generation'] ?? null) === $generation) {
                        $state->background = $allowed ? [...$state->background, 'status' => 'interrupted'] : null;
                        $state->revision++;
                        $state->save();
                        DB::afterCommit(fn () => event(new LiveStateChanged($state->output_token, $state->livePayload())));
                    }
                });
            } catch (\Throwable $error) {
                report($error);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
