<?php

namespace App;

use App\Models\StudioState;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ProgrammeEgress
{
    private const YOUTUBE_INGEST = 'rtmps://a.rtmps.youtube.com/live2/';

    public function configured(): bool
    {
        $origin = parse_url((string) config('programme-stream.origin'));

        return config('programme-stream.enabled') && is_array($origin)
            && ($origin['scheme'] ?? null) === 'https' && filled($origin['host'] ?? null)
            && in_array($origin['path'] ?? '', ['', '/'], true)
            && ! array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($origin))
            && filled(config('studio-audio.url')) && filled(config('studio-audio.key')) && filled(config('studio-audio.secret'));
    }

    public function control(StudioState $state, string $action, array $input = []): array
    {
        if ($action === 'start') {
            abort_unless(($input['destination'] ?? null) === 'youtube', 422, 'Choose YouTube to start a stream.');
        }
        if (! $this->configured() && ! $state->programme_stream) {
            abort_if($action === 'start', 503, 'YouTube streaming is unavailable on this installation.');

            return ['status' => 'idle', 'configured' => false];
        }

        return Cache::lock('programme-stream-'.$state->id, 120)->block(3, function () use ($state, $action, $input) {
            $state->refresh();
            $session = $state->programme_stream;
            if (isset($input['expected_generation'])) {
                abort_unless(($session['generation'] ?? null) === $input['expected_generation'], 409, 'The stream changed. Review it again.');
            }
            if ($action === 'start') {
                abort_unless($this->configured(), 503, 'YouTube streaming is unavailable on this installation.');
                abort_if($session && ! in_array($session['status'], ['ended', 'failed'], true), 409, 'An existing stream must finish first.');
                $session = ['destination' => $input['destination'], 'profile' => $input['profile'], 'key' => $input['stream_key'] ?? app(YouTubeChannel::class)->prepare(User::findOrFail($state->user_id), $input['title']),
                    'generation' => (string) Str::uuid(), 'status' => 'connecting', 'started' => time(), 'attempts' => 0,
                    'output' => hash('sha256', $state->output_token)];
                if (ProgrammeLink::closed($state)) {
                    $state->update(['outputs_closed' => true]);
                }
                $this->launch($state, $session);
            } elseif ($session && ! in_array($session['status'], ['ended', 'failed'], true)) {
                if ($action === 'stop' || $session['output'] !== hash('sha256', $state->output_token)) {
                    $session['status'] = 'stopping';
                    unset($session['key']);
                    $state->update(['programme_stream' => $session]);
                }
                $this->sync($state, $session);
            }

            return ['configured' => $this->configured(), 'status' => $session['status'] ?? 'idle',
                'destination' => $session['destination'] ?? null, 'profile' => $session['profile'] ?? null];
        });
    }

    private function launch(StudioState $state, array &$s): void
    {
        $s['attempts']++;
        $s['started'] = time();
        $s['url'] = ProgrammeLink::rendererUrl($state, config('programme-stream.origin'), ['broadcast' => $s['generation'].'-'.$s['attempts']]);
        unset($s['id']);
        $state->update(['programme_stream' => $s, 'programme_stream_active' => true]);
        $info = $this->rpc('StartWebEgress', ['url' => $s['url'],
            'preset' => $s['profile'] === '1080p30' ? 'H264_1080P_30' : 'H264_720P_30',
            'stream_outputs' => [['protocol' => 'RTMP', 'urls' => [self::YOUTUBE_INGEST.$s['key']]]]]);
        if ($info['rejected'] ?? false) {
            $s['status'] = 'failed';
            unset($s['key'], $s['url']);
            $state->update(['programme_stream' => $s, 'programme_stream_active' => false]);
            abort(422, 'The streaming service rejected this start. Check the service configuration and destination.');
        }
        $jobId = $info['egress_id'] ?? $info['egressId'] ?? null;
        if ($jobId) {
            $s['id'] = $jobId;
            $state->update(['programme_stream' => $s]);
        }
    }

    private function sync(StudioState $state, array &$s): void
    {
        $list = $this->rpc('ListEgress', isset($s['id']) ? ['egress_id' => $s['id']] : ['active' => true]);
        $job = collect($list['items'] ?? [])->first(fn ($item) => isset($s['id'])
            ? ($item['egress_id'] ?? $item['egressId'] ?? null) === $s['id'] : ($item['web']['url'] ?? null) === $s['url']);
        if ($job) {
            $s['id'] = $job['egress_id'] ?? $job['egressId'];
        }
        $status = $job['status'] ?? null;
        if (! $job && $s['status'] !== 'stopping') {
            // A timeout is not evidence that Start failed. Never send another job until a terminal job is identified.
            if (time() - $s['started'] >= 60 && $s['status'] !== 'unconfirmed') {
                $s['status'] = 'unconfirmed';
                $state->update(['programme_stream' => $s]);
            }

            return;
        }
        if (! $job && time() - $s['started'] < 60) {
            return;
        }
        $finished = ! $job || in_array($status, ['EGRESS_COMPLETE', 'EGRESS_FAILED', 'EGRESS_ABORTED', 'EGRESS_LIMIT_REACHED', 3, 4, 5, 6], true);
        $streamFailed = collect($job['stream_results'] ?? $job['streamResults'] ?? [])->contains(fn ($result) => in_array($result['status'] ?? null, ['FAILED', 2], true));
        if ($s['status'] === 'stopping') {
            if ($finished) {
                $s['status'] = 'ended';
            } elseif (! in_array($status, ['EGRESS_ENDING', 2], true)) {
                $this->rpc('StopEgress', ['egress_id' => $s['id']]);
            }
        } elseif (! $finished && $streamFailed) {
            $s['status'] = 'reconnecting';
            if (! in_array($status, ['EGRESS_ENDING', 2], true)) {
                $this->rpc('StopEgress', ['egress_id' => $s['id']]);
            }
        } elseif ($finished && $s['destination'] === 'youtube' && $s['attempts'] < 3 && $this->configured()) {
            $s['status'] = 'reconnecting';
            $this->launch($state, $s);
        } elseif ($finished) {
            $s['status'] = 'failed';
        } else {
            $s['status'] = in_array($status, ['EGRESS_ACTIVE', 1], true) ? 'sending' : 'connecting';
        }
        if (in_array($s['status'], ['ended', 'failed'], true)) {
            unset($s['key'], $s['url']);
        }
        if ($job && $status !== null && in_array($s['status'], ['sending', 'ended', 'failed'], true)) {
            $labels = ['sending' => 'Sending to ingest', 'ended' => 'Stream ended', 'failed' => 'Stream failed'];
            RemoteProductionStatus::observe($state->user_id, 'stream', $labels[$s['status']]);
        }
        if ($state->programme_stream !== $s) {
            $state->update(['programme_stream' => $s, 'outputs_until' => now()->addMinutes(15), 'programme_stream_active' => ! in_array($s['status'], ['ended', 'failed'], true)]);
        }
    }

    private function rpc(string $method, array $body): array
    {
        $encode = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $unsigned = $encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])).'.'.$encode(json_encode([
            'iss' => config('studio-audio.key'), 'exp' => time() + 60, 'video' => ['roomRecord' => true],
        ]));
        $token = $unsigned.'.'.$encode(hash_hmac('sha256', $unsigned, config('studio-audio.secret'), true));
        $url = preg_replace('/^ws/', 'http', config('studio-audio.url'));
        try {
            $response = Http::withToken($token)->withoutRedirecting()->timeout(8)->post(rtrim($url, '/').'/twirp/livekit.Egress/'.$method, $body);
        } catch (ConnectionException) {
            abort(503, 'Streaming service did not acknowledge the request. Checking status.');
        }
        if ($method === 'StartWebEgress' && in_array($response->status(), [400, 401, 403, 404, 422], true)) {
            return ['rejected' => true];
        }
        abort_unless($response->successful(), 503, 'Streaming service could not confirm the request.');

        return $response->json() ?? [];
    }
}
