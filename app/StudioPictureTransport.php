<?php

namespace App;

use App\Models\StudioInputSession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class StudioPictureTransport
{
    public function configured(): bool
    {
        return config('live-inputs.delivery_enabled') && filled(config('studio-audio.url')) && filled(config('studio-audio.key')) && filled(config('studio-audio.secret')) && (int) config('live-inputs.receiver_limit') > 0;
    }

    public function room(StudioInputSession $session, string $input): string
    {
        return 'cuepath-picture-'.$session->id.'-'.$session->generation.'-'.$input;
    }

    public function credentials(StudioInputSession $session, string $input, bool $publish, bool $sourceAudio = false): array
    {
        abort_unless($this->configured(), 503, 'Live picture delivery is not configured.');
        $identity = 'picture-'.$input;
        $grant = ['roomJoin' => true, 'room' => $this->room($session, $input), 'canPublish' => $publish, 'canSubscribe' => ! $publish, 'canPublishData' => false, 'canUpdateOwnMetadata' => false];
        if ($publish) {
            $grant['canPublishSources'] = $sourceAudio ? ['camera', 'microphone'] : ['camera'];
        }

        return ['url' => config('studio-audio.url'), 'token' => $this->token($grant, $publish ? $identity : 'picture-output-'.Str::uuid()), 'identity' => $identity];
    }

    public function create(StudioInputSession $session, string $input): void
    {
        $this->request('CreateRoom', ['name' => $this->room($session, $input), 'max_participants' => 1 + (int) config('live-inputs.receiver_limit'), 'empty_timeout' => 30, 'departure_timeout' => 5], $session, $input);
    }

    public function verify(StudioInputSession $session, string $input): bool
    {
        $p = $this->request('GetParticipant', ['room' => $this->room($session, $input), 'identity' => 'picture-'.$input], $session, $input);

        return collect($p['tracks'] ?? [])->contains(fn ($t) => in_array($t['type'] ?? null, ['VIDEO', 1], true) && ! ($t['muted'] ?? false));
    }

    public function revoke(StudioInputSession $session, string $input): void
    {
        if (! $this->configured()) {
            return;
        }
        $this->request('RemoveParticipant', ['room' => $this->room($session, $input), 'identity' => 'picture-'.$input, 'revoke_token_ts' => (string) now()->timestamp], $session, $input, true);
        $this->request('DeleteRoom', ['room' => $this->room($session, $input)], $session, $input, true);
    }

    private function request(string $method, array $body, StudioInputSession $session, string $input, bool $allowMissing = false): array
    {
        abort_unless($this->configured(), 503, 'Live picture delivery is not configured.');
        try {
            $r = Http::connectTimeout(3)->timeout(8)->withToken($this->token(['room' => $this->room($session, $input), 'roomAdmin' => true, 'roomCreate' => true]))->acceptJson()->post(rtrim(preg_replace('/^ws/', 'http', config('studio-audio.url')), '/').'/twirp/livekit.RoomService/'.$method, $body);
        } catch (ConnectionException) {
            abort(503, 'Live picture delivery service is unavailable. Current Live has not been replaced.');
        }
        if ($allowMissing && $r->json('code') === 'not_found') {
            return [];
        }
        abort_unless($r->successful(), 503, 'Live picture delivery could not be confirmed. Current Live has not been replaced.');

        return $r->json() ?? [];
    }

    private function token(array $video, ?string $identity = null): string
    {
        $encode = fn ($v) => rtrim(strtr(base64_encode(is_string($v) ? $v : json_encode($v, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $claims = ['iss' => config('studio-audio.key'), 'iat' => now()->timestamp, 'nbf' => now()->timestamp - 2, 'exp' => now()->addSeconds(60)->timestamp, 'video' => $video];
        if ($identity) {
            $claims['sub'] = $identity;
        }
        $unsigned = $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode($claims);

        return $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, config('studio-audio.secret'), true));
    }
}
