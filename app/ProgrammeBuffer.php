<?php

namespace App;

use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProgrammeBuffer
{
    public function enabled(): bool
    {
        return (bool) config('live-inputs.buffer_enabled');
    }

    public function allowed(StudioState $state): bool
    {
        $user = User::find($state->user_id);

        return $this->enabled() && $user && app(WorkspaceAccess::class)->allows($user, 'live_inputs')
            && ($user->isOwner() || app(WorkspaceAccess::class)->allows($user, 'team'));
    }

    public function directory(string $run): string
    {
        abort_unless(Str::isUuid($run), 404);

        return rtrim(config('live-inputs.buffer_directory'), '/').'/'.$run;
    }

    public function request(StudioInputSession $session, StudioState $state): void
    {
        $table = DB::table('studio_programme_buffers')->where('studio_state_id', $state->id);
        $hash = hash('sha256', $state->output_token);
        $current = $table->first();
        if ($current && $current->generation === $session->generation && $current->token_hash === $hash) {
            return;
        }
        $table->updateOrInsert(['studio_state_id' => $state->id], [
            'generation' => $session->generation, 'token_hash' => $hash, 'requested_at' => now(),
            'run_id' => null, 'heartbeat_at' => null,
        ]);
    }

    public function status(StudioState $state): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $row = DB::table('studio_programme_buffers')->where('studio_state_id', $state->id)
            ->where('token_hash', hash('sha256', $state->output_token))->first();
        if (! $row || ! $this->allowed($state)) {
            return null;
        }
        if (! StudioInputSession::where('studio_state_id', $state->id)
            ->where('generation', $row->generation)->where('lease_expires_at', '>', now())
            ->whereJsonLength('prepared_inputs', '>', 0)->exists()) {
            return null;
        }
        $playlist = $row->run_id ? $this->directory($row->run_id).'/index.m3u8' : null;
        $seconds = 0;
        if ($playlist && is_file($playlist) && filemtime($playlist) >= time() - 5) {
            preg_match_all('/^#EXTINF:([0-9.]+)/m', (string) @file_get_contents($playlist), $matches);
            $seconds = array_sum($matches[1]);
        }

        return ['run' => $row->run_id, 'seconds' => min(6, (int) floor($seconds)),
            'delayed' => $seconds < 6 && strtotime($row->requested_at) < time() - 15];
    }
}
