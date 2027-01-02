<?php

namespace App;

use App\Models\StudioState;
use Illuminate\Support\Facades\Cache;

class RemoteProductionStatus
{
    public static function observe(int $operator, string $signal, string $label): void
    {
        Cache::put("remote-status:$operator:$signal", [
            'label' => $label, 'at' => now()->getTimestampMs(),
        ], now()->addHour());
    }

    public static function forOutput(StudioState $state, ?array $background): array
    {
        $prefix = "remote-status:{$state->user_id}:";
        $observations = Cache::many([$prefix.'studio', $prefix.'recording', $prefix.'stream']);
        $camera = null;
        if (($background['kind'] ?? null) === 'live_input' && isset($background['confirmed_at'])) {
            $camera = ['label' => $background['title'], 'at' => $background['confirmed_at']];
            if ($background['status'] === 'interrupted') {
                $camera['label'] .= ' · interrupted';
            }
        }

        return [
            'studio' => $observations[$prefix.'studio'],
            'camera' => $camera,
            'recording' => $observations[$prefix.'recording'],
            'stream' => $observations[$prefix.'stream'],
        ];
    }
}
