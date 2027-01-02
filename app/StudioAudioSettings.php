<?php

namespace App;

use App\Models\StudioAudioSession;
use App\Models\StudioState;

class StudioAudioSettings
{
    public function payload(StudioState $state): array
    {
        $saved = $state->audio ?? [];
        $background = $state->background ?? [];
        $clip = in_array($background['kind'] ?? '', ['video', 'live_input'], true);
        $available = $clip && (($background['kind'] ?? '') !== 'live_input' || ($background['audio_available'] ?? false));
        $muted = (bool) ($background['muted'] ?? false);
        $volume = (float) ($background['volume'] ?? 1);
        $status = ! $clip ? 'none' : (! ($background['playing'] ?? false) ? 'paused'
            : (($saved['clip_playback_id'] ?? null) === ($background['playback_id'] ?? null) ? ($saved['clip_status'] ?? 'connecting') : 'connecting'));
        if ($clip && ! ($background['loop'] ?? false) && ($background['metadata']['duration'] ?? 0) > 0) {
            $position = ($background['position'] ?? 0) + (($background['playing'] ?? false) ? max(0, now()->getTimestampMs() - ($background['anchor_at'] ?? now()->getTimestampMs())) / 1000 : 0);
            if ($position >= $background['metadata']['duration']) {
                $status = 'ended';
            }
        }
        if (($background['kind'] ?? '') === 'live_input') {
            $status = ($background['status'] ?? '') === 'live' ? 'playing' : 'unavailable';
        }
        $restored = $clip && ($saved['restore_for'] ?? null) === ($background['playback_id'] ?? null);
        $ducking = ($background['kind'] ?? null) === 'video' && $available && empty($background['source_audio_muted']) && $status === 'playing' && ! $muted && $volume > 0 && ! $restored;
        $session = ! empty($saved['main_generation'])
            ? StudioAudioSession::where('studio_state_id', $state->id)->where('generation', $saved['main_generation'])->first()
            : null;
        $active = $session?->active && $session->expires_at?->isFuture();

        return [
            'main_active' => (bool) $active,
            'main_reserved' => (bool) ($session?->client_id && $session->expires_at?->isFuture()),
            'main_generation' => $session?->generation,
            'main_expires_at' => $session?->expires_at?->getTimestampMs(),
            'projector_sent' => (bool) ($saved['projector_sent'] ?? false),
            'main_sent' => (bool) ($saved['main_sent'] ?? false),
            'main_muted' => (bool) ($saved['main_muted'] ?? false),
            'main_gain' => (float) ($saved['main_gain'] ?? 1),
            'clip_available' => $available,
            'clip_muted' => $muted,
            'clip_gain' => $volume,
            'clip_status' => $status,
            'duck_level' => (float) ($saved['duck_level'] ?? 0.25),
            'ducking' => $ducking,
            'main_restored' => $restored,
            'programme_muted' => (bool) ($saved['programme_muted'] ?? false),
            'programme_gain' => (float) ($saved['programme_gain'] ?? 1),
        ];
    }
}
