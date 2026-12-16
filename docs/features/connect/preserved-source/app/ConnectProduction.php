<?php

namespace App;

use App\Models\ConnectMeeting;
use App\Models\ConnectParticipation;
use App\Models\ConnectProductionCommand;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConnectProduction
{
    public function command(User $actor, ConnectMeeting $meeting, array $data): ConnectProductionCommand
    {
        app(ConnectAccess::class)->manage($actor, $meeting->community);
        abort_unless(app(ConnectMedia::class)->configured(), 503, 'Live media must be configured before using production controls.');
        $command = DB::transaction(function () use ($actor, $meeting, $data): ConnectProductionCommand {
            $meeting = ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
            if ($existing = ConnectProductionCommand::find($data['command_id'])) {
                abort_unless($existing->actor_id === $actor->id && $existing->meeting_id === $meeting->id
                    && $existing->action === $data['action'] && $existing->participation_id === ($data['participation_id'] ?? null), 409, 'This command ID has already been used.');

                return $existing;
            }
            abort_unless($meeting->status === 'active', 409, 'This Meeting is not active.');
            $take = $data['action'] === 'take';
            if ($take) {
                app(ConnectAccess::class)->create($actor);
                abort_unless($meeting->studio_user_id === $actor->id, 409, 'Use the studio bound to this Meeting.');
                abort_unless($meeting->revision === $data['expected_revision'], 409, 'The Meeting changed. Review the current state before sending Live.');
                abort_unless(app(ConnectAccess::class)->mediaHealthy($meeting), 409, 'Programme media is unavailable. Wait for the media service to recover.');
                abort_if(ConnectProductionCommand::where('meeting_id', $meeting->id)->where('status', 'pending')->exists(), 409, 'A production change is still awaiting confirmation.');
                $participant = ConnectParticipation::where('meeting_id', $meeting->id)->whereKey($data['participation_id'])->lockForUpdate()->firstOrFail();
                abort_unless($participant->status === 'ready' && $participant->consented_at && ! $participant->left_at
                    && $participant->last_seen_at?->gt(now()->subSeconds(config('connect.presence_seconds'))), 409, 'The contributor is not ready.');
                app(ConnectAccess::class)->member(User::findOrFail($participant->user_id), $meeting->community);
                $snapshot = array_key_exists('desired_studio', $data) ? $data['desired_studio']['snapshot'] : StudioState::forUser($actor)->snapshot;
                abort_if($snapshot && ($snapshot['layout'] ?? 'full') === 'full' && ! ($snapshot['transparent'] ?? false), 422,
                    'Choose a text layout that leaves Community Feed visible before sending it Live.');
                $participant->update(['status' => 'take_pending']);
            } else {
                // A stop supersedes any outstanding take, including delayed provider acknowledgements.
                ConnectProductionCommand::where('meeting_id', $meeting->id)->where('status', 'pending')->update(['status' => 'superseded']);
            }
            $meeting->increment('revision');

            return ConnectProductionCommand::create(['id' => $data['command_id'], 'meeting_id' => $meeting->id, 'actor_id' => $actor->id,
                'participation_id' => $take ? $participant->id : null, 'generation' => $meeting->generation, 'revision' => $meeting->revision,
                'action' => $data['action'], 'payload' => ['studio_user_id' => $meeting->studio_user_id,
                    'connection_id' => $take ? $participant->connection_id : null, 'media_identity' => $take ? 'participant:'.$participant->id.':'.$participant->media_generation : null, 'participant_user_id' => $take ? $participant->user_id : null,
                    'name' => $take ? $participant->user->name : null, 'camera' => $take && $participant->camera_requested, 'desired_studio' => $data['desired_studio'] ?? null, 'programme' => $data['programme'] ?? null, 'source_id' => 'community-feed:'.$meeting->community_id],
                'expires_at' => now()->addSeconds(config('connect.command_timeout_seconds'))]);
        });
        if ($command->wasRecentlyCreated) {
            try {
                app(ConnectMedia::class)->dispatch($command);
            } catch (\Throwable $exception) {
                $command->update(['failure' => 'Media service did not confirm receipt. Waiting for reconciliation.']);
                report($exception);
            }
        }

        return $command->fresh();
    }

    public function acknowledge(array $event): void
    {
        DB::transaction(function () use ($event): void {
            $meeting = ConnectMeeting::lockForUpdate()->findOrFail($event['meeting_id']);
            abort_unless(hash_equals($meeting->generation, $event['generation']), 409, 'Stale Meeting generation.');
            if (DB::table('connect_media_events')->where('id', $event['event_id'])->exists()) {
                return;
            }
            if ($event['type'] === 'heartbeat') {
                if ($meeting->status === 'active') {
                    $meeting->update(['media_status' => $event['ready'] ? 'ready' : 'unavailable', 'media_heartbeat_at' => now()]);
                    if (! $event['ready']) {
                        $this->invalidate($meeting);
                    }
                }
            } else {
                $command = ConnectProductionCommand::whereKey($event['command_id'])->where('meeting_id', $meeting->id)->lockForUpdate()->firstOrFail();
                abort_unless($meeting->status === 'active' && $command->status === 'pending' && $command->generation === $meeting->generation
                    && $command->revision === $meeting->revision && $event['revision'] === $command->revision
                    && $command->expires_at->isFuture(), 409, 'This production command is no longer current.');
                if ($event['type'] === 'failed') {
                    $this->invalidate($meeting);
                    $meeting->update(['media_status' => 'unavailable']);
                    $command->update(['status' => 'failed', 'failure' => 'The media service could not apply the change.']);
                    ConnectParticipation::where('meeting_id', $meeting->id)->where('status', 'take_pending')->update(['status' => 'approved', 'consented_at' => null, 'media_generation' => (string) Str::uuid()]);
                } else {
                    abort_unless($event['output_ready'] && $event['private_routes_excluded'], 422, 'Output readiness and isolation must be confirmed.');
                    if ($command->action === 'take') {
                        $participant = ConnectParticipation::whereKey($command->participation_id)->lockForUpdate()->firstOrFail();
                        abort_unless($participant->status === 'take_pending' && $participant->connection_id === $command->payload['connection_id'] && 'participant:'.$participant->id.':'.$participant->media_generation === $command->payload['media_identity']
                            && ! $participant->left_at && $participant->last_seen_at?->gt(now()->subSeconds(config('connect.presence_seconds'))), 409, 'Contributor readiness has changed.');
                        app(ConnectAccess::class)->member(User::findOrFail($participant->user_id), $meeting->community);
                    }
                    ConnectParticipation::where('meeting_id', $meeting->id)->whereIn('status', ['on_air', 'take_pending'])->update(['status' => 'watching', 'consented_at' => null, 'approved_at' => null, 'requested_at' => null]);
                    if (isset($participant)) {
                        $participant->update(['status' => 'on_air']);
                    }
                    $state = StudioState::where('user_id', $meeting->studio_user_id)->lockForUpdate()->first();
                    if ($state) {
                        if ($command->payload['desired_studio'] ?? null) {
                            $desired = $command->payload['desired_studio'];
                            abort_unless($state->revision === $desired['revision'], 409, 'The studio changed while the contribution was waiting.');
                            $state->snapshot = $desired['snapshot'];
                            $state->background = $desired['background'];
                            $state->ticker = $desired['ticker'];
                        }
                        $state->update(['community_feed' => isset($participant) ? ['community_id' => $meeting->community_id, 'meeting_id' => $meeting->id,
                            'generation' => $meeting->generation, 'participation_id' => $participant->id, 'name' => $participant->user->name,
                            'camera' => $participant->camera_requested] : null, 'revision' => $state->revision + 1]);
                    }
                    if ($command->action === 'end') {
                        $meeting->update(['status' => 'ended', 'ended_at' => now(), 'media_status' => 'unavailable']);
                        $meeting->participations()->update(['left_at' => now()]);
                    }
                    $command->update(['status' => 'acknowledged', 'acknowledged_at' => now()]);
                }
            }
            DB::table('connect_media_events')->insert(['id' => $event['event_id'], 'meeting_id' => $meeting->id, 'created_at' => now()]);
        });
    }

    public function invalidate(ConnectMeeting $meeting): void
    {
        ConnectProductionCommand::where('meeting_id', $meeting->id)->where('status', 'pending')->update(['status' => 'superseded']);
        $meeting->participations()->whereIn('status', ['on_air', 'take_pending', 'ready'])->update(['status' => 'approved', 'consented_at' => null, 'media_generation' => (string) Str::uuid()]);
        $state = StudioState::where('user_id', $meeting->studio_user_id)->lockForUpdate()->first();
        if ($state && ($state->community_feed['meeting_id'] ?? null) === $meeting->id) {
            $state->update(['community_feed' => null, 'revision' => $state->revision + 1]);
        }
    }
}
