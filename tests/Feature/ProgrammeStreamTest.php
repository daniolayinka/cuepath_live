<?php

namespace Tests\Feature;

use App\Models\StudioState;
use App\Models\User;
use App\ProgrammeBuffer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ProgrammeStreamTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('database.default'));
        $this->artisan('migrate')->assertExitCode(0);
        config(['programme-stream.enabled' => true, 'programme-stream.origin' => 'https://studio.example.test',
            'studio-audio.key' => 'key', 'studio-audio.secret' => 'secret', 'studio-audio.url' => 'wss://rtc.example.test']);
        Http::preventStrayRequests();
    }

    public function test_youtube_cancellation_is_safe_to_repeat_and_preserves_a_newer_attempt(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addDay(), 'studio_live_until' => now()->addDay()]);
        $connection = ['name' => 'Existing channel', 'refresh_token' => 'fixture-token'];
        $owner->forceFill(['youtube_connection' => $connection])->save();
        $pending = ['state' => 'new', 'user' => $owner->id, 'verifier' => 'fixture', 'expires' => now()->addMinutes(10)->timestamp];
        $url = route('youtube.callback', ['error' => 'access_denied']);
        $this->actingAs($owner)->withSession(['youtube_oauth' => $pending]);
        $this->get($url.'&state=old')->assertOk()->assertSee('Back to Studio')->assertSee(route('studio'))->assertSessionHas('youtube_oauth', $pending);
        $this->get($url.'&state=new')->assertOk()->assertSessionMissing('youtube_oauth');
        $this->get($url.'&state=new')->assertOk()->assertSee('YouTube connection cancelled');
        $pending['expires'] = now()->subMinute()->timestamp;
        $this->withSession(['youtube_oauth' => $pending])->get($url.'&state=new')->assertOk()->assertSessionMissing('youtube_oauth');
        $this->assertSame($connection, $owner->fresh()->youtube_connection);
        Http::assertNothingSent();
    }

    public function test_connection_confirmation_is_safe_to_refresh_and_escapes_the_channel_name(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->get(route('youtube.connected'))->assertRedirect(route('studio'));
        $owner->forceFill(['youtube_connection' => ['name' => '<Channel & Co>', 'refresh_token' => 'private-refresh']])->save();
        foreach ([1, 2] as $visit) {
            $this->get(route('youtube.connected'))->assertOk()->assertSee('YouTube channel connected')
                ->assertSee('<Channel & Co>')->assertDontSee('<Channel & Co>', false)->assertDontSee('private-refresh')
                ->assertSee('/brand/cuepath-color.svg')->assertSee(route('studio'));
        }
        Http::assertNothingSent();
    }

    public function test_youtube_errors_and_expired_success_do_not_exchange_tokens(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addDay(), 'studio_live_until' => now()->addDay()]);
        $pending = ['state' => 'current', 'user' => $owner->id, 'verifier' => 'fixture', 'expires' => now()->addMinute()->timestamp];
        $this->actingAs($owner)->withSession(['youtube_oauth' => $pending])
            ->getJson(route('youtube.callback', ['state' => 'current', 'error' => 'server_error']))->assertUnprocessable()->assertJsonPath('message', 'YouTube could not complete the connection. Return to Studio and try again.');
        $pending['expires'] = now()->subMinute()->timestamp;
        $this->withSession(['youtube_oauth' => $pending])->get(route('youtube.callback', ['state' => 'current', 'code' => 'unused']))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_stream_has_one_destination_and_survives_reopening_without_recording_or_taking(): void
    {
        $this->actingAs(User::factory()->create(['paid_until' => now()->addWeek(), 'studio_live_until' => now()->addWeek()]));
        $state = StudioState::forUser();
        $revision = $state->revision;
        $jobs = [['egress_id' => 'job', 'status' => 'EGRESS_ACTIVE']];
        Http::fake([
            '*/StartWebEgress' => Http::response(['egress_id' => 'job']),
            '*/ListEgress' => Http::response(['items' => $jobs]),
            '*/StopEgress' => Http::response([]),
        ]);
        $route = '/studio/output/stream';
        $input = ['destination' => 'youtube', 'profile' => '720p30', 'stream_key' => 'fixture-key'];
        $this->postJson($route, [...$input, 'destination' => 'facebook'])->assertUnprocessable()->assertJsonValidationErrors('destination');
        Http::assertNothingSent();
        $this->postJson($route, $input)->assertOk()->assertJsonPath('status', 'connecting')->assertJsonMissingPath('key');
        $this->postJson($route, $input)->assertConflict();
        $this->getJson($route)->assertOk()->assertJsonPath('status', 'sending');
        $this->deleteJson($route)->assertOk()->assertJsonPath('status', 'stopping');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/StartWebEgress')
            && str_starts_with($r['url'], 'https://studio.example.test/output/'.$state->output_token.'?broadcast=')
            && $r['stream_outputs'][0]['urls'] === ['rtmps://a.rtmps.youtube.com/live2/fixture-key']
            && ! isset($r['file_outputs']));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/StopEgress') && $r['egress_id'] === 'job');
        $this->assertSame($revision, $state->fresh()->revision);
        $this->assertStringNotContainsString('fixture-key', DB::table('studio_states')->where('id', $state->id)->value('programme_stream'));
    }

    public function test_failed_delivery_reconnects_to_selected_destination_and_ignores_preview(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addWeek(), 'studio_live_until' => now()->addWeek()]);
        $this->actingAs($owner);
        $jobs = Http::sequence()->push(['items' => [['egress_id' => 'first', 'status' => 'EGRESS_FAILED']]])
            ->push(['items' => [['egress_id' => 'second', 'status' => 'EGRESS_COMPLETE']]]);
        Http::fake([
            '*/StartWebEgress' => Http::sequence()->push(['egress_id' => 'first'])->push(['egress_id' => 'second']),
            '*/ListEgress' => $jobs,
        ]);
        $route = '/studio/output/stream';
        $this->postJson($route, ['destination' => 'youtube', 'profile' => '1080p30', 'stream_key' => 'private'])
            ->assertOk()->assertJsonPath('destination', 'youtube');
        $this->getJson($route)->assertOk()->assertJsonPath('status', 'reconnecting');
        $this->deleteJson($route)->assertOk()->assertJsonPath('status', 'ended');
        $this->assertFalse((bool) StudioState::forUser()->fresh()->programme_stream_active);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/StartWebEgress')
            && $r['stream_outputs'][0]['urls'] === ['rtmps://a.rtmps.youtube.com/live2/private']
            && $r['preset'] === 'H264_1080P_30');
    }

    public function test_unacknowledged_start_reconciles_the_original_job_before_allowing_another_start(): void
    {
        $this->actingAs(User::factory()->create(['paid_until' => now()->addWeek(), 'studio_live_until' => now()->addWeek()]));
        $url = null;
        $visible = false;
        Http::fake(function ($request) use (&$url, &$visible) {
            if (str_ends_with($request->url(), 'StartWebEgress')) {
                $url = $request['url'];

                return Http::response([], 503);
            }

            return Http::response(['items' => $visible ? [['egress_id' => 'original', 'web' => ['url' => $url], 'status' => 'EGRESS_ACTIVE']] : []]);
        });
        $route = '/studio/output/stream';
        $input = ['destination' => 'youtube', 'profile' => '720p30', 'stream_key' => 'fixture'];
        $this->postJson($route, $input)->assertServiceUnavailable();
        $state = StudioState::forUser();
        $state->update(['programme_stream' => [...$state->programme_stream, 'started' => time() - 65]]);
        $this->getJson($route)->assertOk()->assertJsonPath('status', 'unconfirmed');
        $this->postJson($route, $input)->assertConflict();
        $visible = true;
        $this->getJson($route)->assertOk()->assertJsonPath('status', 'sending');
        $this->assertSame('original', $state->fresh()->programme_stream['id']);
        $this->assertCount(1, Http::recorded(fn ($request) => str_ends_with($request->url(), 'StartWebEgress')));
    }

    public function test_connecting_google_and_starting_a_private_broadcast_without_a_key(): void
    {
        config(['services.google.client_id' => 'client', 'services.google.client_secret' => 'secret']);
        $owner = User::factory()->create(['paid_until' => now()->addWeek(), 'studio_live_until' => now()->addWeek()]);
        $this->actingAs($owner);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'private-refresh']),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['snippet' => ['title' => 'Test channel']]]]),
            'www.googleapis.com/youtube/v3/liveBroadcasts/bind*' => Http::response(['id' => 'broadcast']),
            'www.googleapis.com/youtube/v3/liveBroadcasts*' => Http::response(['id' => 'broadcast']),
            'www.googleapis.com/youtube/v3/liveStreams*' => Http::response(['id' => 'stream', 'cdn' => ['ingestionInfo' => ['streamName' => 'provider-key']]]),
            '*/StartWebEgress' => Http::response(['egress_id' => 'job']),
        ]);
        $this->get('/studio/youtube/callback?state=wrong&code=test')->assertForbidden();
        Http::assertNothingSent();
        $location = $this->get('/studio/youtube/connect')->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('S256', $params['code_challenge_method']);
        $this->get('/studio/youtube/callback?code=fixture&state='.$params['state'])->assertStatus(303)->assertRedirect(route('youtube.connected'));
        $this->assertStringNotContainsString('private-refresh', DB::table('users')->where('id', $owner->id)->value('youtube_connection'));
        $this->getJson('/studio/output/stream')->assertJsonPath('channel', 'Test channel')->assertDontSee('private-refresh');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'liveBroadcasts'));
        $input = ['destination' => 'youtube', 'profile' => '720p30', 'title' => 'Private test'];
        $this->postJson('/studio/output/stream', $input)->assertOk()->assertJsonPath('status', 'connecting')->assertDontSee('provider-key');
        $this->postJson('/studio/output/stream', $input)->assertConflict();
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'liveBroadcasts?') && $r['status']['privacyStatus'] === 'private' && $r['contentDetails']['enableAutoStart']));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'liveBroadcasts/bind') && str_contains($r->url(), 'streamId=stream'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/StartWebEgress') && str_ends_with($r['stream_outputs'][0]['urls'][0], '/provider-key'));
    }

    public function test_stream_polling_cannot_block_youtube_connection_or_recording_stop(): void
    {
        config(['services.google.client_id' => 'client', 'services.google.client_secret' => 'secret']);
        $this->actingAs(User::factory()->create(['paid_until' => now()->addWeek(), 'studio_live_until' => now()->addWeek()]));

        for ($i = 0; $i < 40; $i++) {
            $this->getJson('/studio/output/stream')->assertOk();
        }
        $this->getJson('/studio/output/stream')->assertTooManyRequests();
        $this->get('/studio/youtube/connect')->assertRedirect();
        $this->deleteJson('/studio/output/record/'.Str::uuid())->assertNoContent();
        Http::assertNothingSent();
    }

    public function test_recorder_receives_immediate_programme_while_viewer_buffer_warms(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $state = StudioState::forUser(User::factory()->create());
        $url = '/output/'.$state->output_token;
        $warming = ['seconds' => 0, 'run' => null];
        $buffer = $this->mock(ProgrammeBuffer::class);
        $buffer->shouldReceive('enabled')->andReturn(true);
        $buffer->shouldReceive('status')->once()->andReturn($warming);

        $this->get($url.'?renderer=1')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('autoBuffer', false)->where('initialBuffer', null)->has('initial.revision'));
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('autoBuffer', true)->where('initialBuffer.seconds', 0));
    }

    public function test_local_recording_checks_access_and_capacity_without_starting_a_renderer(): void
    {
        $user = User::factory()->create(['paid_until' => now()->addWeek()]);
        $this->actingAs($user);
        $route = '/studio/output/record/'.Str::uuid();
        $this->postJson($route)->assertForbidden();
        $user->forceFill(['studio_live_until' => now()->addWeek()])->save();
        config(['programme-stream.local_recording' => false]);
        $this->postJson($route)->assertServiceUnavailable();
        config(['programme-stream.local_recording' => true, 'programme-stream.recording_slots' => 0]);
        $this->postJson($route)->assertConflict();
        $this->withHeader('X-CuePath-Recording-Format', 'mp4');
        $this->postJson($route)->assertServiceUnavailable();
        $this->deleteJson($route)->assertNoContent();
    }

    public function test_disabled_or_unentitled_workspace_cannot_start(): void
    {
        Http::fake();
        $owner = User::factory()->create(['paid_until' => now()->addWeek()]);
        $this->actingAs($owner);
        $input = ['destination' => 'youtube', 'profile' => '1080p30', 'stream_key' => 'fixture'];
        $this->postJson('/studio/output/stream', $input)->assertForbidden();
        $owner->forceFill(['studio_live_until' => now()->addWeek()])->save();
        config(['programme-stream.enabled' => false]);
        $this->postJson('/studio/output/stream', $input)->assertServiceUnavailable();
        Http::assertNothingSent();
    }
}
