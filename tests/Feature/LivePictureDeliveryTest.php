<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\Models\User;
use App\ProgrammeBuffer;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class LivePictureDeliveryTest extends TestCase
{
    private array $lease;

    private StudioState $state;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = config('database.default');
        $this->assertTrue(($connection === 'sqlite' && config('database.connections.sqlite.database') === ':memory:') || ($connection === 'mysql' && str_ends_with(config('database.connections.mysql.database'), '_test')), 'A disposable SQLite memory or dedicated MySQL _test database is required.');
        $this->artisan('migrate', ['--force' => true]);
        config(['billing.enforce' => false, 'live-inputs.buffer_enabled' => false, 'live-inputs.enabled' => true, 'live-inputs.delivery_enabled' => true, 'live-inputs.prepared_limit' => 2, 'live-inputs.receiver_limit' => 4, 'studio-audio.url' => 'wss://picture.example.test', 'studio-audio.key' => 'test', 'studio-audio.secret' => 'test-secret']);
        Event::fake([LiveStateChanged::class]);
        Http::preventStrayRequests();
        Http::fake(['https://picture.example.test/*' => Http::response(['tracks' => [['type' => 'VIDEO', 'muted' => false]]])]);
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()]));
        $this->state = StudioState::forUser();
        $client = (string) Str::uuid();
        $this->lease = ['client_id' => $client, ...$this->postJson('/studio/live-inputs/ownership', ['client_id' => $client])->assertOk()->json()];
        $this->lease = array_intersect_key($this->lease, array_flip(['client_id', 'generation']));
    }

    private function source(string $name = 'Capture'): string
    {
        $id = $this->postJson('/studio/live-inputs/sources', ['name' => $name, 'type' => 'camera'])->assertCreated()->json('id');
        $this->postJson('/studio/live-inputs/prepare', [...$this->lease, 'input_id' => $id])->assertOk();

        return $id;
    }

    private function take(string $id): array
    {
        $this->postJson('/studio/live-inputs/publish', [...$this->lease, 'input_id' => $id])->assertOk();

        return $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $id])->assertOk()->assertJsonPath('background.kind', 'live_input')->json();
    }

    public function test_only_committed_source_is_exposed_and_preview_delete_preserves_live_and_main(): void
    {
        $a = $this->source('A');
        $this->state->update(['audio' => ['main_muted' => false, 'main_gain' => .8]]);
        $live = $this->take($a);
        $audio = $live['audio'];
        $b = $this->source('B');
        $this->deleteJson('/studio/live-inputs/sources/'.$b)->assertOk();
        $this->assertSame($a, $this->state->fresh()->background['id']);
        $this->assertEquals($audio, $this->state->fresh()->livePayload()['audio']);
        $this->deleteJson('/studio/live-inputs/sources/'.$a)->assertConflict();
        $this->deleteJson('/studio/live-inputs/prepare', [...$this->lease, 'input_id' => $a])->assertConflict();
        $this->getJson('/output/'.$this->state->output_token.'/picture')->assertOk()->assertJsonMissingPath('receiver_url');
        $token = $this->postJson('/studio/live-inputs/publish', [...$this->lease, 'input_id' => $a])->json('token');
        $claims = json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
        $this->assertSame(['camera'], $claims['video']['canPublishSources']);
    }

    public function test_removing_live_ends_camera_sessions_without_removing_saved_sources_or_base_output(): void
    {
        $id = $this->source();
        $this->take($id);
        config(['studio-audio.enabled' => true, 'studio-audio.main_transport_enabled' => true, 'studio-audio.receiver_limit' => 4]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['https://picture.example.test/*' => Http::response(['tracks' => [['type' => 'AUDIO', 'muted' => false]]])]);
        $this->state->refresh()->update(['audio' => ['main_gain' => .7]]);
        $client = (string) Str::uuid();
        $generation = $this->postJson('/studio/audio/main', ['client_id' => $client])->assertOk()->json('generation');
        $this->postJson('/studio/audio/main/confirm', ['client_id' => $client, 'generation' => $generation])->assertOk()->assertJsonPath('audio.main_active', true);
        $this->getJson('/output/'.$this->state->output_token.'/audio')->assertOk();
        $owner = auth()->user();
        $this->putJson('/billing/studio-live', ['enabled' => false])->assertRedirect();
        $owner->refresh();

        $this->assertNull($this->state->fresh()->background);
        $this->assertEquals(.7, $this->state->fresh()->audio['main_gain']);
        $this->assertDatabaseHas('live_inputs', ['id' => $id]);
        $this->assertNull(StudioInputSession::where('studio_state_id', $this->state->id)->value('live_input_id'));
        $this->getJson('/studio/live-inputs')->assertForbidden();
        $this->getJson('/studio/live-inputs/sources/'.$id.'/invite')->assertForbidden();
        foreach (['publish', 'prepare', 'live', 'recover', 'programme-buffer'] as $action) {
            $this->postJson('/studio/live-inputs/'.$action, [...$this->lease, 'input_id' => $id])->assertForbidden();
        }
        $output = '/output/'.$this->state->output_token;
        $this->getJson($output.'/picture')->assertForbidden();
        $this->getJson($output.'/state?buffer=1')->assertOk()->assertJsonPath('background', null)->assertJsonPath('programme_buffer', null);
        $this->getJson($output.'/audio')->assertOk();
        $this->getJson($output.'/state')->assertOk()->assertJsonPath('audio.main_active', true);
        $this->getJson('/studio/transcribe/groups')->assertOk();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/RemoveParticipant') && $request['identity'] === 'picture-'.$id && isset($request['revoke_token_ts']));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/DeleteRoom'));
        $owner->forceFill(['studio_live_until' => now()->addWeek()])->save();
        $this->getJson('/studio/live-inputs')->assertOk()->assertJsonPath('inputs.0.id', $id);
        $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $id])->assertConflict();
    }

    public function test_expiry_hides_an_in_progress_camera_even_with_an_unchanged_output_revision(): void
    {
        $id = $this->source();
        $take = $this->take($id);
        $owner = auth()->user();
        $owner->forceFill(['studio_live_until' => now()->subMinute()])->save();
        $url = '/output/'.$this->state->output_token;
        $this->getJson($url.'/state?revision='.$take['revision'])->assertOk()->assertJsonMissingPath('unchanged')->assertJsonPath('background', null);
        $this->getJson($url.'/picture')->assertForbidden();
        $this->artisan('live-inputs:reconcile')->assertExitCode(0);
        $this->assertNull($this->state->fresh()->background);
        $this->assertDatabaseHas('live_inputs', ['id' => $id]);
    }

    public function test_buffer_is_shared_by_prepared_cameras_and_scoped_to_the_programme(): void
    {
        $a = $this->source();
        $b = $this->source('Second camera');
        $endpoint = '/studio/live-inputs/programme-buffer';
        $this->postJson($endpoint, [...$this->lease, 'input_id' => $a])->assertServiceUnavailable();
        config(['live-inputs.buffer_enabled' => true, 'live-inputs.buffer_directory' => sys_get_temp_dir().'/cuepath-buffer-test']);
        $this->postJson($endpoint, [...$this->lease, 'input_id' => (string) Str::uuid()])->assertConflict();
        foreach ([$a, $b] as $id) {
            $this->postJson($endpoint, [...$this->lease, 'input_id' => $id])->assertNoContent();
        }
        $this->assertDatabaseCount('studio_programme_buffers', 1);
        $this->assertNull($this->state->fresh()->background);
        $run = (string) Str::uuid();
        DB::table('studio_programme_buffers')->update(['run_id' => $run]);
        $dir = app(ProgrammeBuffer::class)->directory($run);
        File::ensureDirectoryExists($dir);
        try {
            file_put_contents($dir.'/index.m3u8', "#EXTM3U\n".str_repeat("#EXTINF:1.0,\nsegment-0001.ts\n", 6));
            $path = '/output/'.$this->state->output_token;
            $this->getJson($path.'/state?buffer=1')->assertOk()->assertJsonPath('programme_buffer.seconds', 6);
            $this->getJson($path.'/state')->assertJsonMissingPath('programme_buffer');
            $this->get($path.'/buffer/'.$run.'/index.m3u8')->assertOk();
            $other = StudioState::forUser(User::factory()->create(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()]));
            $this->get('/output/'.$other->output_token.'/buffer/'.$run.'/index.m3u8')->assertNotFound();
            DB::table('studio_input_sessions')->where('studio_state_id', $this->state->id)->update(['prepared_inputs' => '[]']);
            $this->getJson($path.'/state?buffer=1')->assertOk()->assertJsonPath('programme_buffer', null);
            $this->state->update(['output_token' => Str::random(64)]);
            $this->get($path.'/buffer/'.$run.'/index.m3u8')->assertNotFound();
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_failed_confirmation_does_not_replace_current_live(): void
    {
        $a = $this->source('A');
        $this->take($a);
        $b = $this->source('B');
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['tracks' => []])]);
        $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $b])->assertConflict();
        $this->assertSame($a, $this->state->fresh()->background['id']);
    }

    public function test_source_loss_accepts_only_the_same_confirmed_take_and_preserves_main(): void
    {
        $a = $this->source();
        $take = $this->take($a);
        $this->state->fresh()->update(['audio' => ['main_muted' => true]]);
        $this->postJson('/studio/live-inputs/interrupted', [...$this->lease, 'input_id' => $a])->assertOk()->assertJsonPath('background.status', 'interrupted')->assertJsonPath('audio.main_muted', true);
        $this->getJson('/output/'.$this->state->output_token.'/picture')->assertGone();
        $body = [...$this->lease, 'input_id' => $a, 'playback_id' => $take['background']['playback_id']];
        $this->postJson('/studio/live-inputs/recover', [...$body, 'playback_id' => (string) Str::uuid()])->assertConflict();
        $this->postJson('/studio/live-inputs/recover', $body)->assertOk()
            ->assertJsonPath('background.playback_id', $body['playback_id'])->assertJsonPath('audio.main_muted', true);
        $this->getJson('/output/'.$this->state->output_token.'/picture')->assertOk();
        $this->take($this->source('Replacement'));
        $this->postJson('/studio/live-inputs/recover', $body)->assertConflict();
    }

    public function test_stop_background_releases_live_protection_and_stale_owners_cannot_take(): void
    {
        $a = $this->source();
        $this->take($a);
        $this->deleteJson('/studio/media/live')->assertOk();
        $this->assertNull(StudioInputSession::where('studio_state_id', $this->state->id)->value('live_input_id'));
        $this->deleteJson('/studio/live-inputs/sources/'.$a)->assertOk();
        $b = $this->source();
        $this->postJson('/studio/live-inputs/live', [...$this->lease, 'generation' => (string) Str::uuid(), 'input_id' => $b])->assertConflict();
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()]));
        $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $b])->assertConflict();
    }

    public function test_graphics_reuse_committed_background_without_restarting_picture(): void
    {
        $a = $this->source();
        $live = $this->take($a);
        $body = GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['input_id' => $a, 'fit' => 'cover'], 'text_style' => ['transparent' => true, 'layout' => 'lower']]])->assertOk()->assertJsonPath('background.playback_id', $live['background']['playback_id'])->assertJsonPath('background.fit', 'cover')->assertJsonPath('snapshot.transparent', true);
        $other = $this->source('Other');
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['input_id' => $other, 'fit' => 'contain']]])->assertConflict();
    }

    public function test_lease_expiry_revokes_delivery_and_does_not_stop_main(): void
    {
        $a = $this->source();
        $this->take($a);
        StudioInputSession::where('studio_state_id', $this->state->id)->update(['lease_expires_at' => now()->subSecond()]);
        $this->getJson('/output/'.$this->state->output_token.'/picture')->assertGone();
        $this->artisan('live-inputs:reconcile')->assertSuccessful();
        $this->assertSame('interrupted', $this->state->fresh()->background['status']);
    }

    public function test_camera_audio_is_optional_muted_by_default_and_independent_of_main(): void
    {
        $id = $this->source();
        $this->state->update(['audio' => ['main_sent' => true, 'main_gain' => .8]]);
        $publish = $this->postJson('/studio/live-inputs/publish', [...$this->lease, 'input_id' => $id, 'audio_enabled' => true])->assertOk();
        $claims = json_decode(base64_decode(strtr(explode('.', $publish->json('token'))[1], '-_', '+/')), true);
        $this->assertSame(['camera', 'microphone'], $claims['video']['canPublishSources']);
        $live = $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $id, 'audio_enabled' => true])->assertOk()->assertJsonPath('background.source_audio_muted', true)->assertJsonPath('background.audio_available', true);
        $this->patchJson('/studio/live-inputs/live', ['input_id' => $id, 'playback_id' => $live->json('background.playback_id'), 'source_audio_muted' => false])->assertOk()->assertJsonPath('background.muted', false)->assertJsonPath('audio.ducking', false)->assertJsonPath('audio.main_sent', true)->assertJsonPath('audio.main_gain', .8);
    }

    public function test_phone_mute_follows_the_take_and_can_change_on_air_without_changing_main(): void
    {
        $id = $this->postJson('/studio/live-inputs/sources', ['name' => 'Phone', 'type' => 'vdo', 'receiver_url' => 'https://vdo.ninja/?view=testphone'])->assertCreated()->json('id');
        $this->postJson('/studio/live-inputs/prepare', [...$this->lease, 'input_id' => $id])->assertOk();
        $live = $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $id, 'audio_enabled' => true])->assertOk()->assertJsonPath('background.source_audio_muted', true)->assertJsonPath('audio.ducking', false);
        $take = ['input_id' => $id, 'playback_id' => $live->json('background.playback_id')];
        $this->patchJson('/studio/live-inputs/live', [...$take, 'source_audio_muted' => false])->assertOk()->assertJsonPath('audio.ducking', false)->assertJsonPath('audio.main_sent', false);
        $this->patchJson('/studio/live-inputs/live', [...$take, 'playback_id' => (string) Str::uuid(), 'source_audio_muted' => true])->assertConflict();
        $this->assertFalse($this->state->fresh()->background['source_audio_muted']);
    }
}
