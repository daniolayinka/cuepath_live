<?php

namespace App;

use App\Models\StudioAudioSession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class StudioAudioTransport
{
    public function configured(): bool
    {
        return config('studio-audio.enabled') && config('studio-audio.main_transport_enabled') && filled(config('studio-audio.url')) && filled(config('studio-audio.key'))
            && filled(config('studio-audio.secret')) && (int) config('studio-audio.receiver_limit') > 0;
    }

    public function room(StudioAudioSession $session): string
    {
        return 'cuepath-main-'.$session->id.'-'.$session->generation;
    }

    public function identity(StudioAudioSession $session): string
    {
        return 'main-'.$session->generation;
    }

    public function credentials(StudioAudioSession $session, bool $publish): array
    {
        abort_unless($this->configured(), 503, 'Main audio delivery is not configured. Clip controls remain available.');
        $identity = $publish ? $this->identity($session) : 'output-'.Str::uuid();
        $video = ['roomJoin' => true, 'room' => $this->room($session), 'canPublish' => $publish, 'canSubscribe' => ! $publish, 'canPublishData' => false, 'canUpdateOwnMetadata' => false];
        if ($publish) {
            $video['canPublishSources'] = ['microphone'];
        }

        return ['url' => config('studio-audio.url'), 'token' => $this->token($video, $identity), 'identity' => $this->identity($session)];
    }

    public function create(StudioAudioSession $session): void
    {
        $this->request('CreateRoom', ['name' => $this->room($session), 'max_participants' => 1 + (int) config('studio-audio.receiver_limit'), 'empty_timeout' => 30, 'departure_timeout' => 5], $session);
    }

    public function verify(StudioAudioSession $session): bool
    {
        $participant = $this->request('GetParticipant', ['room' => $this->room($session), 'identity' => $this->identity($session)], $session);

        return collect($participant['tracks'] ?? [])->contains(fn ($track) => in_array($track['type'] ?? null, ['AUDIO', 0], true) && ! ($track['muted'] ?? false));
    }

    public function revoke(StudioAudioSession $session): void
    {
        $this->request('RemoveParticipant', ['room' => $this->room($session), 'identity' => $this->identity($session), 'revoke_token_ts' => (string) now()->timestamp], $session, true);
        $this->request('DeleteRoom', ['room' => $this->room($session)], $session, true);
    }

    private function request(string $method, array $body, StudioAudioSession $session, bool $allowMissing = false): array
    {
        abort_unless($this->configured(), 503, 'Main audio delivery is not configured.');
        $url = preg_replace('/^wss:/', 'https:', preg_replace('/^ws:/', 'http:', config('studio-audio.url')));
        try {
            $response = Http::connectTimeout(3)->timeout(8)->withToken($this->token(['room' => $this->room($session), 'roomAdmin' => true, 'roomCreate' => true]))
                ->acceptJson()->post(rtrim($url, '/').'/twirp/livekit.RoomService/'.$method, $body);
        } catch (ConnectionException) {
            abort(503, 'The Main audio service is unavailable. Reconnect explicitly to retry.');
        }
        if ($allowMissing && in_array($response->json('code'), ['not_found'], true)) {
            return [];
        }
        abort_unless($response->successful(), 503, 'The Main audio service could not complete the connection.');

        return $response->json() ?? [];
    }

    private function token(array $video, ?string $identity = null): string
    {
        $encode = fn ($value) => rtrim(strtr(base64_encode(is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $payload = ['iss' => config('studio-audio.key'), 'iat' => now()->timestamp, 'nbf' => now()->timestamp - 2, 'exp' => now()->addSeconds(60)->timestamp, 'video' => $video];
        if ($identity) {
            $payload['sub'] = $identity;
        }
        $unsigned = $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode($payload);

        return $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, config('studio-audio.secret'), true));
    }
}
