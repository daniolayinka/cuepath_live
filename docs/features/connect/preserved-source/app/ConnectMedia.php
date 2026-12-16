<?php

namespace App;

use App\Models\ConnectMeeting;
use App\Models\ConnectProductionCommand;
use Illuminate\Support\Facades\Http;

class ConnectMedia
{
    public function configured(): bool
    {
        return filled(config('connect.media_url')) && strlen((string) config('connect.media_secret')) >= 32;
    }

    public function request(string $path, array $payload): array
    {
        abort_unless($this->configured(), 503, 'Live media is not configured. Community management is available; live contribution is unavailable.');
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        $result = Http::connectTimeout(3)->timeout(8)->withHeaders([
            'X-Connect-Timestamp' => $timestamp,
            'X-Connect-Signature' => hash_hmac('sha256', $timestamp.'.'.$path.'.'.$body, config('connect.media_secret')),
        ])->withBody($body, 'application/json')->post(rtrim(config('connect.media_url'), '/').$path);
        abort_unless($result->successful(), 503, 'The media service is unavailable. No contribution has been confirmed live.');

        $data = $result->json();
        abort_unless(is_array($data), 503, 'The media service returned an invalid response.');

        return $data;
    }

    public function dispatch(ConnectProductionCommand $command): void
    {
        $this->request('/v1/commands', ['id' => $command->id, 'meeting_id' => $command->meeting_id, 'generation' => $command->generation,
            'participation_id' => $command->participation_id, 'revision' => $command->revision, 'action' => $command->action, 'expires_at' => $command->expires_at->toIso8601String(), ...$command->payload]);
    }

    public function credentials(ConnectMeeting $meeting, string $capability, string $identity): array
    {
        $result = $this->request('/v1/credentials', ['meeting_id' => $meeting->id, 'generation' => $meeting->generation,
            'capability' => $capability, 'identity' => $identity]);
        abort_unless(in_array($result['protocol'] ?? '', ['livekit'], true) && filled($result['url'] ?? null) && filled($result['token'] ?? null), 503, 'The media service returned an invalid connection.');

        return array_intersect_key($result, array_flip(['url', 'token', 'protocol']));
    }
}
