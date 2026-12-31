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
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()]));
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
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth()]));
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
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()]));
        $this->getJson('/studio/live-inputs/sources/'.$id.'/configuration')->assertNotFound();
        $this->getJson('/studio/live-inputs')->assertJsonCount(0, 'inputs');
        $this->deleteJson('/studio/live-inputs/sources/'.$id)->assertNotFound();
        $this->actingAs(User::factory()->create(['account_owner_id' => $owner->id]));
        $this->getJson('/studio/live-inputs')->assertJsonCount(1, 'inputs');
    }

    public function test_remote_camera_invites_are_stable_private_and_scoped_to_saved_generated_inputs(): void
    {
        $owner = auth()->user();
        $sources = '/studio/live-inputs/sources';
        $phone = ['name' => 'Stage phone', 'type' => 'phone'];
        $this->postJson($sources, [...$phone, 'receiver_url' => 'https://vdo.ninja/?view=external'])->assertUnprocessable();
        $first = $this->postJson($sources, $phone)->assertCreated()->assertJsonPath('type', 'vdo')
            ->assertJsonPath('is_phone_camera', true)->assertJsonMissingPath('receiver_url')->assertJsonMissingPath('sender_url')->json('id');
        $second = $this->postJson($sources, $phone)->assertCreated()->json('id');
        $endpoint = $sources.'/'.$first;
        $response = $this->getJson($endpoint.'/invite')->assertOk();
        $invite = $response->json('sender_url');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertMatchesRegularExpression('~^https://vdo\.ninja/\?push=[A-Za-z0-9]{40}&webcam$~', $invite);
        parse_str(parse_url($invite, PHP_URL_QUERY), $sender);
        $stream = $sender['push'];
        $this->assertStringContainsString('?view='.$stream.'&', $this->getJson($endpoint.'/configuration')->assertOk()->json('receiver_url'));
        $this->assertStringNotContainsString($stream, $this->getJson('/studio/live-inputs')->getContent());
        $this->assertStringNotContainsString($stream, LiveInput::findOrFail($first)->getRawOriginal('receiver_url'));
        $this->assertNotSame($invite, $this->getJson($sources.'/'.$second.'/invite')->assertOk()->json('sender_url'));
        $manual = $this->postJson($sources, ['name' => 'External', 'type' => 'vdo', 'receiver_url' => 'https://vdo.ninja/?view=other', 'is_phone_camera' => true])->assertCreated()->json('id');
        $this->getJson($sources.'/'.$manual.'/invite')->assertNotFound();
        $this->getJson($sources.'/'.$this->camera().'/invite')->assertNotFound();
        $this->actingAs(User::factory()->create(['account_owner_id' => $owner->id]));
        $this->putJson($endpoint, [...$phone, 'name' => 'Renamed phone'])->assertOk();
        $this->getJson($endpoint.'/invite')->assertOk()->assertJsonPath('sender_url', $invite);
        $this->assertSame(0, StudioInputSession::count());
        $this->assertStringNotContainsString($stream, json_encode(StudioState::forUser()->livePayload()));
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth(), 'studio_live_until' => now()->addMonth()]));
        $this->getJson($endpoint.'/invite')->assertNotFound();
        auth()->logout();
        $this->getJson($endpoint.'/invite')->assertUnauthorized();
    }

    public function test_editing_an_existing_source_preserves_its_group_and_protects_active_connections(): void
    {
        $group = $this->postJson('/studio/live-inputs/groups', ['name' => 'Cameras'])->assertCreated()->json('id');
        $id = $this->postJson('/studio/live-inputs/sources', ['name' => 'Camera', 'type' => 'camera', 'group_id' => $group])->assertCreated()->json('id');
        $endpoint = '/studio/live-inputs/sources/'.$id;
        $phone = ['type' => 'vdo', 'receiver_url' => 'https://vdo.ninja/?view=newPhone', 'name' => 'Phone'];
        $this->putJson($endpoint, $phone)->assertOk()->assertJsonPath('id', $id)->assertJsonPath('group_id', $group)->assertJsonMissingPath('receiver_url');
        $url = $this->getJson($endpoint.'/configuration')->assertOk()->json('receiver_url');
        $this->assertStringContainsString('view=newPhone', $url);
        $lease = $this->acquire();
        $this->postJson('/studio/live-inputs/prepare', [...$lease, 'input_id' => $id])->assertOk();
        $this->putJson($endpoint, [...$phone, 'receiver_url' => $url, 'name' => 'Stage phone'])->assertOk();
        $this->putJson($endpoint, [...$phone, 'receiver_url' => 'https://vdo.ninja/?view=replacement'])->assertConflict();
        $this->assertSame($url, LiveInput::findOrFail($id)->receiver_url);
        $this->assertSame(1, LiveInput::count());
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
        $this->assertFalse($routes->contains(fn ($route) => str_starts_with($route->uri(), 'connect') || str_starts_with($route->uri(), 'studio/connect') || (str_ends_with($route->uri(), '/connect') && $route->uri() !== 'studio/youtube/connect')));
        foreach (['studio/live-inputs', 'studio/audio/main', 'output/{token}/audio', 'output/{token}/picture'] as $uri) {
            $this->assertTrue($routes->contains(fn ($route) => $route->uri() === $uri), $uri);
        }
        $this->assertArrayNotHasKey('community_feed', StudioState::forUser()->livePayload());
    }
}
