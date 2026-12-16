<?php

namespace Tests\Feature;

use App\Models\LiveInput;
use App\Models\MediaGroup;
use App\Models\StudioInputSession;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

class LiveInputsFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Only disposable databases are accepted; existing customer tables are never reset here.
        $connection = config('database.default');
        $this->assertTrue(($connection === 'sqlite' && config('database.connections.sqlite.database') === ':memory:') || ($connection === 'mysql' && str_ends_with(config('database.connections.mysql.database'), '_test')), 'A disposable SQLite memory or dedicated MySQL _test database is required.');
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['live-inputs.enabled' => true, 'live-inputs.prepared_limit' => 2, 'billing.enforce' => false]);
        $this->actingAs(User::factory()->create());
    }

    private function camera(string $name = 'Capture card'): string
    {
        return $this->postJson('/studio/live-inputs/sources', ['name' => $name, 'type' => 'camera'])->assertCreated()->json('id');
    }

    private function acquire(?string $client = null): array
    {
        $client ??= (string) Str::uuid();

        return ['client_id' => $client, ...$this->postJson('/studio/live-inputs/ownership', ['client_id' => $client])->assertOk()->json()];
    }

    public function test_feature_is_disabled_by_default_and_requires_media_entitlement(): void
    {
        config(['live-inputs.enabled' => false]);
        $this->getJson('/studio/live-inputs')->assertNotFound();
        $this->getJson('/studio/live-inputs/sources/'.Str::uuid().'/configuration')->assertNotFound();
        config(['live-inputs.enabled' => true, 'billing.enforce' => true]);
        $this->getJson('/studio/live-inputs')->assertForbidden();
    }

    public function test_private_receiver_is_encrypted_and_only_revealed_through_scoped_setup_access(): void
    {
        $owner = auth()->user();
        $private = 'https://vdo.ninja/?view=privateExample&password=receiverExample';
        $id = $this->postJson('/studio/live-inputs/sources', ['name' => 'Phone picture', 'type' => 'vdo', 'receiver_url' => $private])
            ->assertCreated()->assertJsonMissingPath('receiver_url')->assertJsonPath('has_receiver_link', true)->json('id');
        $source = LiveInput::findOrFail($id);
        $this->assertStringNotContainsString('privateExample', $source->getRawOriginal('receiver_url'));
        $this->getJson('/studio/live-inputs')->assertOk()->assertJsonMissingPath('inputs.0.receiver_url')->assertJsonPath('media_ready', false);
        $response = $this->getJson('/studio/live-inputs/sources/'.$id.'/configuration')->assertOk();
        $this->assertStringContainsString('noaudio=', $response->json('receiver_url'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->actingAs(User::factory()->create());
        $this->getJson('/studio/live-inputs/sources/'.$id.'/configuration')->assertNotFound();
        $this->getJson('/studio/live-inputs')->assertJsonCount(0, 'inputs');
        $this->deleteJson('/studio/live-inputs/sources/'.$id)->assertNotFound();
        $this->actingAs(User::factory()->create(['account_owner_id' => $owner->id]));
        $this->getJson('/studio/live-inputs')->assertJsonCount(1, 'inputs');
    }

    public function test_arbitrary_pages_sender_links_and_workspace_device_ids_are_rejected(): void
    {
        foreach (['https://example.test/?view=sample', 'https://vdo.ninja/?push=sample', 'https://vdo.ninja/?view=one&view=two', 'https://vdo.ninja/?view=one&room=other', 'https://user@vdo.ninja/?view=sample'] as $url) {
            $this->postJson('/studio/live-inputs/sources', ['name' => 'Invalid source', 'type' => 'vdo', 'receiver_url' => $url])->assertUnprocessable();
        }
        $this->postJson('/studio/live-inputs/sources', ['name' => 'Local camera', 'type' => 'camera', 'device_id' => 'not-portable'])->assertUnprocessable();
        $this->assertSame(0, LiveInput::count());
    }

    public function test_takeover_invalidates_stale_renew_and_release_without_affecting_the_new_owner(): void
    {
        $first = $this->acquire();
        $secondClient = (string) Str::uuid();
        $this->postJson('/studio/live-inputs/ownership', ['client_id' => $secondClient])->assertConflict();
        $second = $this->postJson('/studio/live-inputs/ownership', ['client_id' => $secondClient, 'takeover' => true])->assertOk()->json();
        $this->assertNotSame($first['generation'], $second['generation']);
        $this->patchJson('/studio/live-inputs/ownership', $first)->assertConflict();
        $this->deleteJson('/studio/live-inputs/ownership', $first)->assertConflict();
        $this->patchJson('/studio/live-inputs/ownership', ['client_id' => $secondClient, 'generation' => $second['generation']])->assertOk();
        $this->travel(46)->seconds();
        $this->patchJson('/studio/live-inputs/ownership', ['client_id' => $secondClient, 'generation' => $second['generation']])->assertConflict();
        $renewed = $this->acquire($secondClient);
        $this->assertNotSame($second['generation'], $renewed['generation']);
    }

    public function test_inactive_deletion_clears_prepared_references_and_keeps_another_live_source(): void
    {
        $a = $this->camera('A');
        $b = $this->camera('B');
        $lease = $this->acquire();
        $this->postJson('/studio/live-inputs/prepare', [...$lease, 'input_id' => $a])->assertOk();
        $this->postJson('/studio/live-inputs/prepare', [...$lease, 'input_id' => $b])->assertOk();
        $state = StudioState::forUser();
        $session = StudioInputSession::where('studio_state_id', $state->id)->firstOrFail();
        // Simulated server reference; this is not a media/on-air acceptance test.
        $session->update(['live_input_id' => $a]);
        $this->deleteJson('/studio/live-inputs/sources/'.$b)->assertOk();
        $this->assertSame($a, $session->fresh()->live_input_id);
        $this->assertSame([$a], $session->fresh()->prepared_inputs);
        $this->assertNotNull(LiveInput::find($a));
        $this->deleteJson('/studio/live-inputs/sources/'.$a)->assertConflict()->assertJsonPath('message', 'Currently Live. Stop or replace this source before removing.');
        $this->deleteJson('/studio/live-inputs/ownership', $lease)->assertConflict();
        $this->travel(46)->seconds();
        $this->postJson('/studio/live-inputs/ownership', ['client_id' => $lease['client_id']])->assertConflict();
    }

    public function test_groups_reuse_the_library_and_preparation_has_explicit_capacity_without_publishing(): void
    {
        $group = $this->postJson('/studio/live-inputs/groups', ['name' => 'Stage'])->assertCreated()->json('id');
        $id = $this->postJson('/studio/live-inputs/sources', ['name' => 'Stage camera', 'type' => 'camera', 'group_id' => $group])->assertCreated()->json('id');
        $other = MediaGroup::create(['name' => 'Video clips', 'kind' => 'video', 'user_id' => auth()->id()]);
        $this->postJson('/studio/live-inputs/sources', ['name' => 'Wrong group', 'type' => 'camera', 'group_id' => $other->id])->assertUnprocessable();
        $this->deleteJson('/studio/live-inputs/groups/'.$group)->assertOk();
        $this->assertNull(LiveInput::findOrFail($id)->group_id);
        $lease = $this->acquire();
        foreach ([$id, $this->camera('B')] as $source) {
            $this->postJson('/studio/live-inputs/prepare', [...$lease, 'input_id' => $source])->assertOk()->assertJsonPath('media_ready', false);
        }
        $this->postJson('/studio/live-inputs/prepare', [...$lease, 'input_id' => $this->camera('C')])->assertConflict();
        $this->assertNull(StudioState::forUser()->background);
        $this->assertNull(StudioInputSession::firstOrFail()->live_input_id);
        $this->assertFileDoesNotExist(database_path('migrations/2026_12_13_022521_create_connect_communities_and_meetings.php'));
    }

    public function test_studio_release_excludes_connect_routes_and_preserves_audio_and_picture_endpoints(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes());
        $this->assertFalse($routes->contains(fn ($route) => str_starts_with($route->uri(), 'connect') || str_starts_with($route->uri(), 'studio/connect') || str_ends_with($route->uri(), '/connect')));
        foreach (['studio/live-inputs', 'studio/audio/main', 'output/{token}/audio', 'output/{token}/picture'] as $uri) {
            $this->assertTrue($routes->contains(fn ($route) => $route->uri() === $uri), $uri);
        }
        $this->assertArrayNotHasKey('community_feed', StudioState::forUser()->livePayload());
    }
}
