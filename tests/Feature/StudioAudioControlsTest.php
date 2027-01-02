<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\LiveInput;
use App\Models\StudioAudioSession;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudioAudioControlsTest extends TestCase
{
    private StudioState $state;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = config('database.default');
        $this->assertTrue(($connection === 'sqlite' && config('database.connections.sqlite.database') === ':memory:') || ($connection === 'mysql' && str_ends_with(config('database.connections.mysql.database'), '_test')), 'A disposable SQLite memory or dedicated MySQL _test database is required.');
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.enforce' => false, 'studio-audio.enabled' => true, 'studio-audio.main_transport_enabled' => true, 'studio-audio.url' => 'wss://audio.example.test', 'studio-audio.key' => 'test-key', 'studio-audio.secret' => 'test-secret', 'studio-audio.receiver_limit' => 4]);
        Event::fake([LiveStateChanged::class]);
        Http::preventStrayRequests();
        Http::fake(['https://audio.example.test/*' => Http::response(['tracks' => [['type' => 'AUDIO', 'muted' => false]]])]);
        $this->actingAs(User::factory()->create());
        $this->state = StudioState::forUser();
    }

    private function clip(): array
    {
        $background = ['id' => (string) Str::uuid(), 'playback_id' => (string) Str::uuid(), 'kind' => 'video', 'source' => 'url', 'title' => 'Test clip', 'url' => 'https://media.example.test/clip.mp4', 'playing' => true, 'position' => 5, 'anchor_at' => now()->getTimestampMs(), 'muted' => false, 'volume' => 1, 'loop' => false, 'metadata' => ['duration' => 120]];
        $this->state->update(['background' => $background]);

        return $background;
    }

    private function connectMain(): array
    {
        $client = (string) Str::uuid();
        $start = $this->postJson('/studio/audio/main', ['client_id' => $client])->assertOk()->assertJsonPath('live.audio.main_active', false)->json();
        $lease = ['client_id' => $client, 'generation' => $start['generation']];
        $this->postJson('/studio/audio/main/confirm', $lease)->assertOk()->assertJsonPath('audio.main_active', true);

        return $lease;
    }

    public function test_clip_mute_changes_audio_without_restarting_or_reanchoring_live_picture(): void
    {
        $background = $this->clip();
        $this->patchJson('/studio/audio', ['clip_muted' => true, 'clip_gain' => .7, 'main_muted' => true])->assertOk()->assertJsonPath('audio.clip_muted', true)->assertJsonPath('audio.main_muted', true);
        $expected = [...$background, 'muted' => true, 'volume' => .7];
        $actual = $this->state->fresh()->background;
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
        $this->patchJson('/studio/audio', ['clip_muted' => false])->assertOk()->assertJsonPath('audio.main_muted', true);
    }

    public function test_live_clip_controls_reject_empty_output_and_invalid_levels(): void
    {
        $this->patchJson('/studio/audio', ['clip_muted' => true])->assertUnprocessable();
        $this->patchJson('/studio/audio', ['duck_level' => 1])->assertUnprocessable();
        $this->patchJson('/studio/audio', ['main_gain' => -1])->assertUnprocessable();
    }

    public function test_actual_playback_ducks_main_and_each_stop_state_restores_without_unmuting_main(): void
    {
        $background = $this->clip();
        $lease = $this->connectMain();
        $this->patchJson('/studio/audio', ['main_muted' => true])->assertOk();
        foreach (['paused', 'ended', 'unavailable'] as $status) {
            $this->postJson('/studio/audio/clip-state', [...$lease, 'playback_id' => $background['playback_id'], 'status' => 'playing'])->assertOk()->assertJsonPath('audio.ducking', true)->assertJsonPath('audio.duck_level', .25);
            $this->postJson('/studio/audio/clip-state', [...$lease, 'playback_id' => $background['playback_id'], 'status' => $status])->assertOk()->assertJsonPath('audio.ducking', false)->assertJsonPath('audio.main_muted', true);
        }
        $this->postJson('/studio/audio/clip-state', [...$lease, 'playback_id' => $background['playback_id'], 'status' => 'playing'])->assertOk();
        $this->patchJson('/studio/audio', ['clip_muted' => true])->assertOk()->assertJsonPath('audio.ducking', false);
        $this->patchJson('/studio/audio', ['clip_muted' => false])->assertOk()->assertJsonPath('audio.ducking', true);
        $this->patchJson('/studio/audio', ['restore_main' => true])->assertOk()->assertJsonPath('audio.ducking', false);
        $this->patchJson('/studio/audio', ['restore_main' => false])->assertOk()->assertJsonPath('audio.ducking', true);
    }

    public function test_stale_preview_or_old_playback_observations_do_not_change_live_clip_policy(): void
    {
        $this->clip();
        $lease = $this->connectMain();
        $this->postJson('/studio/audio/clip-state', [...$lease, 'playback_id' => (string) Str::uuid(), 'status' => 'playing'])->assertOk()->assertJsonPath('audio.ducking', false);
    }

    public function test_receiver_token_can_only_subscribe_and_public_state_contains_no_credentials(): void
    {
        $this->getJson('/output/'.$this->state->output_token.'/audio')->assertGone();
        $this->connectMain();
        $result = $this->getJson('/output/'.$this->state->output_token.'/audio')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $claims = json_decode(base64_decode(strtr(explode('.', $result['token'])[1], '-_', '+/')), true);
        $this->assertTrue($claims['video']['canSubscribe']);
        $this->assertFalse($claims['video']['canPublish']);
        $payload = $this->getJson('/output/'.$this->state->output_token.'/state')->assertOk()->json();
        $this->assertArrayNotHasKey('credentials', $payload['audio']);
        $this->assertArrayNotHasKey('token', $payload['audio']);
        $this->assertStringNotContainsString('test-secret', json_encode($payload));
    }

    public function test_other_tab_requires_explicit_takeover_and_old_owner_cannot_renew_or_stop(): void
    {
        $old = $this->connectMain();
        $client = (string) Str::uuid();
        $this->postJson('/studio/audio/main', ['client_id' => $client])->assertConflict();
        $this->postJson('/studio/audio/main', ['client_id' => $client, 'takeover' => true])->assertOk()->assertJsonPath('live.audio.main_active', false);
        $this->patchJson('/studio/audio/main', $old)->assertConflict();
        $this->deleteJson('/studio/audio/main', $old)->assertConflict();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/RemoveParticipant') && isset($r['revoke_token_ts']));
    }

    public function test_other_workspace_and_expired_sessions_cannot_receive_main(): void
    {
        $lease = $this->connectMain();
        $this->actingAs(User::factory()->create());
        $other = StudioState::forUser();
        $this->getJson('/output/'.$other->output_token.'/audio')->assertGone();
        $this->patchJson('/studio/audio/main', $lease)->assertConflict();
        StudioAudioSession::where('studio_state_id', $this->state->id)->update(['expires_at' => now()->subSecond()]);
        $this->getJson('/output/'.$this->state->output_token.'/audio')->assertGone();
        $this->assertFalse($this->state->fresh()->livePayload()['audio']['main_active']);
        $this->artisan('studio-audio:reconcile')->assertSuccessful();
        $this->assertNull(StudioAudioSession::where('studio_state_id', $this->state->id)->value('client_id'));
    }

    public function test_pending_connection_is_reserved_and_stale_observation_sequences_are_ignored(): void
    {
        $background = $this->clip();
        $client = (string) Str::uuid();
        $start = $this->postJson('/studio/audio/main', ['client_id' => $client])->assertOk()->assertJsonPath('live.audio.main_reserved', true)->json();
        $this->postJson('/studio/audio/main', ['client_id' => (string) Str::uuid()])->assertConflict();
        $lease = ['client_id' => $client, 'generation' => $start['generation']];
        $this->postJson('/studio/audio/main/confirm', $lease)->assertOk();
        $this->postJson('/studio/audio/clip-state', [...$lease, 'playback_id' => $background['playback_id'], 'status' => 'paused', 'observation_sequence' => 2])->assertOk()->assertJsonPath('audio.ducking', false);
        $this->postJson('/studio/audio/clip-state', [...$lease, 'playback_id' => $background['playback_id'], 'status' => 'playing', 'observation_sequence' => 1])->assertOk()->assertJsonPath('audio.ducking', false);
        config(['studio-audio.main_transport_enabled' => false]);
        $this->postJson('/studio/audio/main', ['client_id' => $client])->assertStatus(503);
        $this->patchJson('/studio/audio', ['clip_muted' => true])->assertOk();
    }

    public function test_transport_failure_never_marks_main_active_and_disabled_user_cannot_receive(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['code' => 'unavailable'], 503)]);
        $this->postJson('/studio/audio/main', ['client_id' => (string) Str::uuid()])->assertStatus(503);
        $this->assertFalse($this->state->fresh()->livePayload()['audio']['main_active']);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['tracks' => [['type' => 'AUDIO', 'muted' => false]]])]);
        $this->connectMain();
        auth()->user()->forceFill(['is_active' => false])->save();
        $this->getJson('/output/'.$this->state->output_token.'/audio')->assertForbidden();
        $this->assertNull($this->state->fresh()->livePayload()['audio']);
    }

    public function test_main_send_is_explicit_and_independent_of_capture_mute_and_media(): void
    {
        $this->assertFalse($this->state->livePayload()['audio']['main_sent']);
        $background = $this->clip();
        $this->patchJson('/studio/audio', ['main_sent' => true])->assertOk()->assertJsonPath('audio.main_sent', true)->assertJsonPath('audio.main_muted', false);
        $this->patchJson('/studio/audio', ['main_muted' => true])->assertOk()->assertJsonPath('audio.main_sent', true);
        $this->patchJson('/studio/audio', ['main_sent' => false])->assertOk()->assertJsonPath('audio.main_sent', false)->assertJsonPath('audio.main_muted', true);
        $this->assertEquals($background, $this->state->fresh()->background);
    }

    public function test_projector_audio_is_off_by_default_and_independent_of_stream_audio(): void
    {
        $this->assertFalse($this->state->livePayload()['audio']['projector_sent']);
        $this->patchJson('/studio/audio', ['projector_sent' => true])->assertOk()
            ->assertJsonPath('audio.projector_sent', true)->assertJsonPath('audio.main_sent', false);
        $this->patchJson('/studio/audio', ['main_sent' => true])->assertOk()->assertJsonPath('audio.projector_sent', true);
        $this->patchJson('/studio/audio', ['projector_sent' => false])->assertOk()->assertJsonPath('audio.main_sent', true);
    }

    public function test_operator_can_unmute_the_current_camera_while_sending_main_and_stop_the_mix(): void
    {
        $user = auth()->user();
        $user->forceFill(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()])->save();
        $input = LiveInput::create(['user_id' => $user->workspaceId(), 'name' => 'Remote guest', 'type' => 'vdo']);
        $playback = (string) Str::uuid();
        $this->state->update(['background' => ['id' => $input->id, 'kind' => 'live_input', 'playback_id' => $playback, 'source_audio_muted' => true, 'audio_available' => true, 'status' => 'live']]);
        $this->patchJson('/studio/audio', ['main_sent' => true, 'programme_muted' => false])->assertOk();
        $this->patchJson('/studio/audio', ['live_input_playback' => (string) Str::uuid(), 'clip_muted' => false])->assertConflict();
        $this->patchJson('/studio/audio', ['live_input_playback' => $playback, 'clip_muted' => false])->assertOk()
            ->assertJsonPath('background.source_audio_muted', false)->assertJsonPath('audio.main_sent', true);
        $this->patchJson('/studio/audio', ['main_sent' => false, 'programme_muted' => true])->assertOk()
            ->assertJsonPath('audio.programme_muted', true)->assertJsonPath('background.source_audio_muted', false);
    }

    public function test_live_input_audio_controls_do_not_replace_the_live_picture_or_main_intent(): void
    {
        auth()->user()->forceFill(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()])->save();
        $background = ['id' => (string) Str::uuid(), 'playback_id' => (string) Str::uuid(), 'kind' => 'live_input', 'status' => 'live', 'audio_available' => true, 'muted' => false, 'volume' => 1];
        $this->state->update(['background' => $background, 'audio' => ['main_sent' => false]]);
        $this->patchJson('/studio/audio', ['clip_muted' => true, 'clip_gain' => .6])->assertOk()->assertJsonPath('audio.clip_available', true)->assertJsonPath('audio.clip_muted', true)->assertJsonPath('audio.main_sent', false)->assertJsonPath('audio.ducking', false);
        $this->assertEquals([...$background, 'muted' => true, 'volume' => .6], $this->state->fresh()->background);
        $this->patchJson('/studio/audio', ['clip_muted' => false])->assertOk()->assertJsonPath('audio.clip_status', 'playing')->assertJsonPath('audio.ducking', false);
    }
}
