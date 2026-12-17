<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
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
        config(['billing.enforce' => false, 'live-inputs.enabled' => true, 'live-inputs.delivery_enabled' => true, 'live-inputs.prepared_limit' => 2, 'live-inputs.receiver_limit' => 4, 'studio-audio.url' => 'wss://picture.example.test', 'studio-audio.key' => 'test', 'studio-audio.secret' => 'test-secret']);
        Event::fake([LiveStateChanged::class]);
        Http::preventStrayRequests();
        Http::fake(['https://picture.example.test/*' => Http::response(['tracks' => [['type' => 'VIDEO', 'muted' => false]]])]);
        $this->actingAs(User::factory()->create());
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
        $this->assertSame(['camera', 'microphone'], $claims['video']['canPublishSources']);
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

    public function test_source_loss_requires_explicit_retake_and_cannot_unmute_main(): void
    {
        $a = $this->source();
        $this->take($a);
        $this->state->fresh()->update(['audio' => ['main_muted' => true]]);
        $this->postJson('/studio/live-inputs/interrupted', [...$this->lease, 'input_id' => $a])->assertOk()->assertJsonPath('background.status', 'interrupted')->assertJsonPath('audio.main_muted', true);
        $this->getJson('/output/'.$this->state->output_token.'/picture')->assertGone();
        $this->take($a);
        $this->getJson('/output/'.$this->state->output_token.'/picture')->assertOk();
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
        $this->actingAs(User::factory()->create());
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

    public function test_taking_an_audio_enabled_feed_preserves_independent_main_routing(): void
    {
        $id = $this->source();
        $this->state->update(['audio' => ['main_sent' => false, 'main_muted' => true]]);
        $this->postJson('/studio/live-inputs/live', [...$this->lease, 'input_id' => $id, 'audio_enabled' => true])->assertOk()->assertJsonPath('background.muted', false)->assertJsonPath('background.volume', 1)->assertJsonPath('audio.main_sent', false)->assertJsonPath('audio.main_muted', true);
    }
}
