<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\User;
use App\R2MediaStorage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Event::fake([LiveStateChanged::class]);
    }

    private function owner(): StudioState
    {
        $this->actingAs(User::factory()->create());

        return StudioState::factory()->create();
    }

    private function link(string $kind = 'video'): array
    {
        return ['title' => 'Service video', 'kind' => $kind, 'url' => 'https://media.example.test/welcome.mp4'];
    }

    public function test_video_and_file_groups_are_separate_and_removing_a_group_keeps_its_assets(): void
    {
        $this->owner();
        $group = $this->postJson('/studio/media/groups', ['name' => 'Sunday videos', 'kind' => 'video'])->assertCreated()->json('id');
        $files = $this->postJson('/studio/media/groups', ['name' => 'Sunday documents', 'kind' => 'file'])->assertCreated()->json('id');
        $asset = $this->postJson('/studio/media/assets', [...$this->link(), 'group_id' => $group])->assertCreated()->assertJsonPath('group_id', $group)->json('id');
        $this->postJson('/studio/media/assets', [...$this->link(), 'group_id' => $files])->assertUnprocessable();
        $this->patchJson("/studio/media/assets/$asset/group", ['group_id' => $files])->assertUnprocessable();
        $this->patchJson("/studio/media/groups/$group", ['name' => 'Renamed videos'])->assertOk()->assertJsonPath('name', 'Renamed videos');
        $this->getJson('/studio/media')->assertJsonCount(2, 'groups');
        $this->postJson('/studio/media/live', ['asset_id' => $asset])->assertOk();
        $this->deleteJson("/studio/media/groups/$group")->assertOk();
        $this->assertDatabaseHas('media_assets', ['id' => $asset, 'group_id' => null]);
        $this->assertSame($asset, StudioState::findOrFail(1)->background['id']);
    }

    public function test_groups_cannot_be_changed_or_used_by_another_owner(): void
    {
        $this->owner();
        $group = $this->postJson('/studio/media/groups', ['name' => 'Private', 'kind' => 'video'])->json('id');
        $this->actingAs(User::factory()->create());
        $this->getJson('/studio/media')->assertJsonCount(0, 'groups');
        $this->patchJson("/studio/media/groups/$group", ['name' => 'Changed'])->assertNotFound();
        $this->deleteJson("/studio/media/groups/$group")->assertNotFound();
        $this->postJson('/studio/media/assets', [...$this->link(), 'group_id' => $group])->assertUnprocessable();
    }

    public function test_library_and_controls_require_sign_in_and_upload_requires_r2(): void
    {
        $this->getJson('/studio/media')->assertUnauthorized();
        $this->postJson('/studio/media/live')->assertUnauthorized();
        $this->owner();
        config(['filesystems.disks.r2.key' => null]);
        $this->getJson('/studio/media')->assertOk()->assertJsonPath('cloud_ready', false);
        $this->postJson('/studio/media/uploads', ['title' => 'Video', 'size' => 100, 'content_type' => 'video/mp4'])->assertStatus(503);
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_media_links_are_normalized_without_fetching_arbitrary_websites(): void
    {
        $this->owner();
        $this->postJson('/studio/media/assets', [...$this->link(), 'url' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->postJson('/studio/media/assets', [...$this->link(), 'url' => 'https://youtu.be/M7lc1UVf-VE'])->assertCreated()->assertJsonPath('source', 'youtube')->assertJsonPath('metadata.video_id', 'M7lc1UVf-VE');
        $this->postJson('/studio/media/assets', [...$this->link('slides'), 'url' => 'https://other.example.test/presentation/d/e/test/pub'])->assertUnprocessable();
        $this->postJson('/studio/media/assets', [...$this->link('slides'), 'url' => 'https://docs.google.com/presentation/d/e/exampleId/pub'])->assertCreated()->assertJsonPath('source', 'slides');
    }

    public function test_playback_and_graphics_are_independent_and_stale_controls_are_rejected(): void
    {
        $state = $this->owner();
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Existing words', 'transparent' => true]]);
        $asset = $this->postJson('/studio/media/assets', $this->link())->assertCreated()->json('id');
        $background = $this->postJson('/studio/media/live', ['asset_id' => $asset, 'playing' => true, 'position' => 12])->assertOk()->assertJsonPath('snapshot.body', 'Existing words')->json('background');
        $this->patchJson('/studio/media/live', ['asset_id' => $asset, 'playback_id' => $background['playback_id'], 'action' => 'pause'])->assertOk()->assertJsonPath('background.playing', false);
        $this->patchJson('/studio/media/live', ['asset_id' => $asset, 'playback_id' => $background['playback_id'], 'action' => 'seek', 'position' => 35])->assertOk()->assertJsonPath('background.position', 35);
        $this->deleteJson('/studio/live')->assertOk()->assertJsonPath('snapshot', null)->assertJsonPath('background.id', $asset);
        $second = $this->postJson('/studio/media/live', ['asset_id' => $asset])->assertOk()->json('background');
        $this->assertNotSame($background['playback_id'], $second['playback_id']);
        $this->patchJson('/studio/media/live', ['asset_id' => $asset, 'playback_id' => $background['playback_id'], 'action' => 'play'])->assertConflict();
        $this->deleteJson('/studio/media/assets/'.$asset)->assertConflict();
        $this->deleteJson('/studio/media/live')->assertOk()->assertJsonPath('background', null);
        $this->deleteJson('/studio/media/assets/'.$asset)->assertOk();
        $this->assertDatabaseCount('media_assets', 0);
        $this->getJson('/output/'.$state->output_token.'/state')->assertOk()->assertJsonStructure(['server_time']);
    }

    public function test_owner_assets_cannot_be_read_changed_or_published_by_another_user(): void
    {
        $this->owner();
        $id = $this->postJson('/studio/media/assets', $this->link())->json('id');
        $this->postJson('/studio/media/live', ['asset_id' => $id])->assertOk();
        $this->actingAs(User::factory()->create());
        $this->getJson('/studio/media')->assertJsonCount(0, 'assets');
        $this->postJson('/studio/media/live', ['asset_id' => $id])->assertNotFound();
        $this->getJson("/studio/media/assets/$id/file")->assertNotFound();
        $this->deleteJson("/studio/media/assets/$id")->assertNotFound();
        $this->deleteJson('/studio/media/live')->assertOk();
        $this->assertSame($id, StudioState::findOrFail(1)->background['id']);
    }

    public function test_direct_upload_is_verified_before_playback_and_quota_is_reserved(): void
    {
        $state = $this->owner();
        $this->mock(R2MediaStorage::class, function ($mock): void {
            $mock->shouldReceive('configured')->andReturn(true);
            $mock->shouldReceive('upload')->andReturn(['url' => 'https://bucket.example.test/signed-put', 'headers' => ['Content-Type' => 'application/pdf']]);
            $mock->shouldReceive('verify')->once()->andReturn(false);
            $mock->shouldReceive('verify')->once()->andReturn(true);
            $mock->shouldReceive('playback')->andReturn('https://bucket.example.test/signed-get');
        });
        config(['media.library_limit_bytes' => 150]);
        $upload = $this->postJson('/studio/media/uploads', ['title' => 'Slides.pdf', 'content_type' => 'application/pdf', 'size' => 100])->assertCreated()->assertJsonPath('headers.Content-Type', 'application/pdf');
        $id = $upload->json('asset.id');
        $upload->assertJsonMissingPath('asset.path');
        $this->postJson('/studio/media/uploads', ['title' => 'Other.pdf', 'content_type' => 'application/pdf', 'size' => 100])->assertUnprocessable();
        $this->postJson('/studio/media/live', ['asset_id' => $id])->assertUnprocessable();
        $this->postJson("/studio/media/assets/$id/complete", ['pages' => 3])->assertUnprocessable();
        $this->postJson("/studio/media/assets/$id/complete", ['pages' => 3])->assertOk()->assertJsonPath('status', 'ready');
        $this->postJson('/studio/media/live', ['asset_id' => $id, 'page' => 4])->assertUnprocessable();
        $background = $this->postJson('/studio/media/live', ['asset_id' => $id, 'page' => 2])->assertOk()->assertJsonPath('background.page', 2)->json('background');
        $this->get($background['url'])->assertRedirect('https://bucket.example.test/signed-get');
        $this->get('/output/'.str_repeat('x', 64).'/media/'.$id)->assertNotFound();
        $this->patchJson('/studio/media/live', ['asset_id' => $id, 'playback_id' => $background['playback_id'], 'action' => 'page', 'page' => 3])->assertOk()->assertJsonPath('background.page', 3);
        $this->assertNull($state->fresh()->snapshot);
    }

    public function test_metadata_and_finished_video_restart_are_validated(): void
    {
        $this->owner();
        $id = $this->postJson('/studio/media/assets', $this->link())->json('id');
        $this->patchJson("/studio/media/assets/$id/metadata", ['duration' => -1])->assertUnprocessable();
        $this->patchJson("/studio/media/assets/$id/metadata", ['duration' => 30])->assertOk()->assertJsonPath('metadata.duration', 30);
        $background = $this->postJson('/studio/media/live', ['asset_id' => $id, 'position' => 30, 'playing' => false])->assertOk()->json('background');
        $this->patchJson('/studio/media/live', ['asset_id' => $id, 'playback_id' => $background['playback_id'], 'action' => 'play'])->assertOk()->assertJsonPath('background.position', 0)->assertJsonPath('background.playing', true);
        $this->actingAs(User::factory()->create());
        $this->patchJson("/studio/media/assets/$id/metadata", ['duration' => 60])->assertNotFound();
    }

    public function test_r2_urls_are_signed_without_uploading_through_php_or_exposing_the_secret(): void
    {
        config(['filesystems.disks.r2.key' => 'EXAMPLEACCESSKEY', 'filesystems.disks.r2.secret' => 'example-secret-never-in-a-url', 'filesystems.disks.r2.bucket' => 'test-media', 'filesystems.disks.r2.endpoint' => 'https://example.r2.cloudflarestorage.com']);
        Storage::forgetDisk('r2');
        $asset = new MediaAsset(['path' => 'stream-assets/1/example.mp4', 'content_type' => 'video/mp4']);
        $signed = (new R2MediaStorage)->upload($asset);
        $this->assertStringContainsString('X-Amz-Signature=', $signed['url']);
        $this->assertStringNotContainsString('example-secret-never-in-a-url', $signed['url']);
        $this->assertStringStartsWith('https://example.r2.cloudflarestorage.com/test-media/stream-assets/1/example.mp4?', $signed['url']);
        $this->assertArrayNotHasKey('Host', $signed['headers']);
    }
}
