<?php

namespace App\Console\Commands;

use App\ConnectMedia;
use App\ConnectProduction;
use App\Models\ConnectMeeting;
use App\Models\ConnectProductionCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileConnectMeetings extends Command
{
    protected $signature = 'connect:reconcile';

    protected $description = 'Expire stale participant readiness and reconcile uncertain media commands without restoring publication';

    public function handle(): int
    {
        foreach (ConnectMeeting::where('status', 'active')->cursor() as $meeting) {
            $expired = $meeting->participations()->whereNull('left_at')->where('last_seen_at', '<=', now()->subSeconds(config('connect.presence_seconds')))->get();
            foreach ($expired as $participant) {
                if (app(ConnectMedia::class)->configured()) {
                    try {
                        $result = app(ConnectMedia::class)->request('/v1/revoke', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation,
                            'identity' => 'participant:'.$participant->id.':'.$participant->media_generation, 'all_access' => true, 'audience_identity' => 'participant:'.$participant->id.':'.$participant->connection_id]);
                        if (($result['revoked'] ?? false) !== true) {
                            continue;
                        }
                    } catch (\Throwable $exception) {
                        report($exception);

                        continue;
                    }
                }
                DB::transaction(function () use ($meeting, $participant): void {
                    $meeting = ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
                    if (in_array($participant->status, ['on_air', 'take_pending'], true)) {
                        app(ConnectProduction::class)->invalidate($meeting);
                        $meeting->increment('revision');
                    }
                    $participant->update(['status' => 'disconnected', 'left_at' => now(), 'consented_at' => null]);
                });
            }
            $uncertain = ConnectProductionCommand::where('meeting_id', $meeting->id)->where('status', 'pending')->where('expires_at', '<=', now())->exists();
            if ($uncertain || ($meeting->media_heartbeat_at && $meeting->media_heartbeat_at->lte(now()->subSeconds(config('connect.media_stale_seconds'))))) {
                try {
                    if (app(ConnectMedia::class)->configured()) {
                        app(ConnectMedia::class)->request('/v1/meetings/stop', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation]);
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
                DB::transaction(function () use ($meeting): void {
                    $meeting = ConnectMeeting::lockForUpdate()->findOrFail($meeting->id);
                    app(ConnectProduction::class)->invalidate($meeting);
                    $meeting->update(['media_status' => 'unavailable', 'revision' => $meeting->revision + 1]);
                });
            }
        }

        return self::SUCCESS;
    }
}
