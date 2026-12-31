<?php

namespace App;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class YouTubeChannel
{
    private const API = 'https://www.googleapis.com/youtube/v3/';

    public function token(array $grant): array
    {
        try {
            $response = Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/token', $grant + [
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
            ]);
        } catch (ConnectionException) {
            abort(503, 'Google could not be reached. Try again.');
        }
        abort_unless($response->successful() && filled($response->json('access_token')), 422, 'Reconnect your YouTube channel with Google and try again.');

        return $response->json();
    }

    public function identify(string $accessToken): string
    {
        $channels = $this->request($accessToken, 'GET', 'channels', ['part' => 'snippet', 'mine' => 'true']);
        $title = data_get($channels, 'items.0.snippet.title');
        abort_unless(filled($title), 422, 'Choose a Google account with a YouTube channel.');

        return $title;
    }

    public function prepare(User $user, string $title): string
    {
        $refresh = $user->youtube_connection['refresh_token'] ?? null;
        abort_unless($refresh, 422, 'Connect your YouTube channel with Google first.');
        $access = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refresh])['access_token'];
        $broadcast = $this->request($access, 'POST', 'liveBroadcasts', ['part' => 'snippet,status,contentDetails'], [
            'snippet' => ['title' => $title, 'scheduledStartTime' => now()->toRfc3339String()],
            'status' => ['privacyStatus' => 'private'],
            'contentDetails' => ['enableAutoStart' => true, 'enableAutoStop' => true],
        ]);
        $broadcastId = $broadcast['id'] ?? null;
        abort_unless($broadcastId, 502, 'YouTube could not confirm the new broadcast.');
        $streamId = null;
        try {
            $stream = $this->request($access, 'POST', 'liveStreams', ['part' => 'snippet,cdn,contentDetails'], [
                'snippet' => ['title' => $title],
                'cdn' => ['ingestionType' => 'rtmp', 'resolution' => 'variable', 'frameRate' => 'variable'],
                'contentDetails' => ['isReusable' => false],
            ]);
            $streamId = $stream['id'] ?? null;
            $key = data_get($stream, 'cdn.ingestionInfo.streamName');
            abort_unless($streamId && filled($key), 502, 'YouTube did not return the streaming destination.');
            $this->request($access, 'POST', 'liveBroadcasts/bind', ['part' => 'id', 'id' => $broadcastId, 'streamId' => $streamId]);

            return $key;
        } catch (\Exception $exception) {
            foreach (['liveBroadcasts' => $broadcastId, 'liveStreams' => $streamId] as $resource => $id) {
                if ($id) {
                    try {
                        $this->request($access, 'DELETE', $resource, ['id' => $id]);
                    } catch (\Exception) {
                        logger()->warning('YouTube broadcast setup cleanup pending', ['resource' => $resource, 'id' => $id]);
                    }
                }
            }
            throw $exception;
        }
    }

    private function request(string $access, string $method, string $resource, array $query, array $body = []): array
    {
        try {
            $response = Http::withToken($access)->timeout(8)->send($method, self::API.$resource, ['query' => $query] + ($body ? ['json' => $body] : []));
        } catch (ConnectionException) {
            abort(503, 'YouTube did not respond. Check YouTube Studio before retrying.');
        }
        abort_unless($response->successful(), 422, 'YouTube could not complete setup. Check that live streaming is enabled on your channel and that CuePath has permission.');

        return $response->json() ?? [];
    }
}
