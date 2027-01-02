<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\MediaAsset;
use App\Models\MediaGroup;
use App\Models\StudioState;
use App\Models\User;
use App\R2MediaStorage;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaWorkflowTest extends TestCase
{
    public function test_late_stop_cannot_clear_a_new_take_of_the_same_video(): void
    {
        $state = $this->owner();
        $id = $this->postJson('/studio/media/assets', $this->link())->assertCreated()->json('id');
        $take = ['asset_id' => $id, 'playing' => true];
        $first = $this->postJson('/studio/media/live', $take)->assertOk()->json('background.playback_id');
        $requestId = (string) Str::uuid();
        $second = $this->postJson('/studio/media/live', [...$take, 'take_request_id' => $requestId])->assertOk()->assertJsonPath('background.take_request_id', $requestId)->json('background.playback_id');
        $this->deleteJson('/studio/media/live', ['playback_id' => $first])->assertConflict();
        $this->getJson('/output/'.$state->output_token.'/state')->assertJsonPath('background.playback_id', $second);
        $this->deleteJson('/studio/media/live', ['playback_id' => $second])->assertOk()->assertJsonPath('background', null);
    }

    public function test_preparing_another_video_preserves_live_audio_and_output_mute_only_changes_audio_settings(): void
    {
        $state = $this->owner();
        $liveAsset = $this->postJson('/studio/media/assets', $this->link())->assertCreated()->json('id');
        $previewAsset = $this->postJson('/studio/media/assets', [...$this->link(), 'title' => 'Next video', 'url' => 'https://media.example.test/next.mp4'])->assertCreated()->json('id');
        $background = $this->postJson('/studio/media/live', ['asset_id' => $liveAsset, 'playing' => true, 'muted' => false, 'position' => 20, 'volume' => 0.8])->assertOk()->json('background');

        $this->postJson('/studio/media/prepare', ['asset_id' => $previewAsset])->assertOk()->assertJsonPath('prepared_media.id', $previewAsset);
        $this->assertEquals($background, $state->fresh()->background);
        $control = ['asset_id' => $liveAsset, 'playback_id' => $background['playback_id'], 'action' => 'settings'];
        $this->patchJson('/studio/media/live', [...$control, 'muted' => true])->assertOk()->assertJsonPath('background.muted', true)->assertJsonPath('background.playing', true);
        $muted = $state->fresh()->background;
        $this->assertEquals([...$background, 'muted' => true, 'position' => $muted['position'], 'anchor_at' => $muted['anchor_at']], $muted);
        $this->assertEqualsWithDelta(20, $muted['position'] - ($muted['anchor_at'] - $background['anchor_at']) / 1000, 0.01);
        $this->getJson('/output/'.$state->output_token.'/state')->assertOk()->assertJsonPath('background.muted', true);
        $this->patchJson('/studio/media/live', [...$control, 'muted' => false])->assertOk()->assertJsonPath('background.muted', false);
        $unmuted = $state->fresh()->background;
        $this->assertEquals([...$background, 'position' => $unmuted['position'], 'anchor_at' => $unmuted['anchor_at']], $unmuted);
        $this->assertEqualsWithDelta(20, $unmuted['position'] - ($unmuted['anchor_at'] - $background['anchor_at']) / 1000, 0.01);
    }

    public function test_saved_video_mute_applies_only_to_that_video_on_its_next_take(): void
    {
        $state = $this->owner();
        $clip = $this->postJson('/studio/media/assets', $this->link())->json('id');
        $other = $this->postJson('/studio/media/assets', [...$this->link(), 'title' => 'Other clip'])->json('id');
        $this->postJson('/studio/media/live', ['asset_id' => $clip, 'playing' => true])->assertOk()->assertJsonPath('background.muted', false);
        $this->patchJson("/studio/media/assets/$clip/metadata", ['mute_on_take' => true])->assertOk()->assertJsonPath('metadata.mute_on_take', true);
        $this->assertFalse($state->fresh()->background['muted']);
        $this->postJson('/studio/media/live', ['asset_id' => $clip, 'playing' => true])->assertOk()
            ->assertJsonPath('background.muted', true)->assertJsonPath('background.playing', true)
            ->assertJsonPath('audio.main_muted', false)->assertJsonPath('audio.ducking', false);
        $this->postJson('/studio/media/live', ['asset_id' => $other])->assertOk()->assertJsonPath('background.muted', false);
    }

    public function test_new_image_and_youtube_links_are_ready_to_preview_in_the_create_response(): void
    {
        $state = $this->owner();
        foreach ([
            ['kind' => 'image', 'url' => 'https://media.example.test/poster.png', 'source' => 'url'],
            ['kind' => 'video', 'url' => 'https://youtu.be/JW5s9Md4U2U', 'source' => 'youtube'],
        ] as $link) {
            $group = $this->postJson('/studio/media/groups', ['name' => 'Event media', 'kind' => $link['kind']])->assertCreated()->json('id');
            $asset = $this->postJson('/studio/media/assets', [
                'group_id' => $group, 'title' => 'Event media', 'kind' => $link['kind'], 'url' => $link['url'],
            ])->assertCreated()->assertJsonPath('status', 'ready')->assertJsonPath('source', $link['source'])->json();

            $this->postJson('/studio/media/prepare', ['asset_id' => $asset['id']])->assertOk()->assertJsonPath('prepared_media.id', $asset['id']);
            $this->getJson('/studio/media')->assertOk()->assertJsonFragment(['id' => $asset['id'], 'status' => 'ready']);
        }
        $this->assertNull($state->fresh()->background);
    }

    public function test_image_library_and_slideshow_choices_are_scoped_to_the_current_workspace(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $own = $this->postJson('/studio/media/assets', [...$this->link('image'), 'title' => 'Workspace image'])->assertCreated()->json('id');
        $this->actingAs($other);
        $foreign = $this->postJson('/studio/media/assets', [...$this->link('image'), 'title' => 'Other workspace image'])->assertCreated()->json('id');
        $this->actingAs(User::factory()->create(['account_owner_id' => $owner->id]));
        $this->getJson('/studio/media')->assertOk()->assertJsonCount(1, 'assets')->assertJsonPath('assets.0.id', $own)->assertJsonMissing(['id' => $foreign]);
        $data = ['group_id' => $this->mediaGroupId('slideshow'), 'title' => 'Team slides', 'images' => [$own], 'interval' => 5, 'automatic' => false, 'loop' => true, 'transition' => 'cut'];
        $this->postJson('/studio/media/slideshows', $data)->assertCreated();
        $this->postJson('/studio/media/slideshows', [...$data, 'images' => [$foreign]])->assertUnprocessable();
    }

    public function test_media_names_can_be_edited_only_by_their_workspace_and_do_not_change_live(): void
    {
        $this->owner();
        $asset = $this->postJson('/studio/media/assets', $this->link())->assertCreated()->json('id');
        $published = $this->postJson('/studio/media/live', ['asset_id' => $asset])->assertOk()->json();
        $this->patchJson("/studio/media/assets/$asset", ['title' => 'Opening video'])->assertOk()->assertJsonPath('title', 'Opening video');
        $this->assertDatabaseHas('media_assets', ['id' => $asset, 'title' => 'Opening video']);
        $this->assertEquals($published['background'], StudioState::first()->background);
        $this->patchJson("/studio/media/assets/$asset", ['title' => ''])->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->patchJson("/studio/media/assets/$asset", ['title' => 'Other owner'])->assertNotFound();
    }

    public function test_a_background_can_be_hidden_and_restored_without_stopping_playback_or_clearing_text(): void
    {
        $state = $this->owner();
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Keep this text']]);
        $asset = $this->postJson('/studio/media/assets', $this->link())->assertCreated()->json('id');
        $published = $this->postJson('/studio/media/live', ['asset_id' => $asset, 'playing' => true, 'keep_graphics' => true])->assertOk()->json();
        $control = ['asset_id' => $asset, 'playback_id' => $published['background']['playback_id'], 'action' => 'settings'];
        $this->patchJson('/studio/media/live', [...$control, 'hidden' => true])->assertOk()->assertJsonPath('background.hidden', true)->assertJsonPath('background.playing', true)->assertJsonPath('snapshot.body', 'Keep this text');
        $this->patchJson('/studio/media/live', [...$control, 'hidden' => false])->assertOk()->assertJsonPath('background.hidden', false)->assertJsonPath('background.playback_id', $control['playback_id']);
        $this->patchJson('/studio/media/live', [...$control, 'playback_id' => (string) Str::uuid(), 'hidden' => true])->assertConflict();
    }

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
        return ['group_id' => $this->mediaGroupId($kind === 'slides' ? 'file' : $kind), 'title' => 'Service video', 'kind' => $kind, 'url' => 'https://media.example.test/welcome.mp4'];
    }

    public function test_video_and_file_groups_are_separate_and_group_deletion_removes_its_assets(): void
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
        $this->deleteJson("/studio/media/groups/$group", ['delete_items' => true, 'expected_count' => 1])->assertConflict();
        $this->assertDatabaseHas('media_assets', ['id' => $asset, 'group_id' => $group]);
        $this->deleteJson('/studio/media/live')->assertOk();
        $this->deleteJson("/studio/media/groups/$group", ['delete_items' => true, 'expected_count' => 1])->assertOk()->assertJsonPath('deleted_items', 1);
        $this->assertDatabaseMissing('media_assets', ['id' => $asset]);
        $this->assertDatabaseMissing('media_groups', ['id' => $group]);
    }

    public function test_assets_require_a_group_on_creation_and_cannot_be_detached(): void
    {
        $this->owner();
        $link = $this->link();
        $asset = $this->postJson('/studio/media/assets', $link)->assertCreated()->json('id');
        unset($link['group_id']);
        $this->postJson('/studio/media/assets', $link)->assertJsonValidationErrors('group_id');
        $this->patchJson("/studio/media/assets/$asset/group", ['group_id' => null])->assertJsonValidationErrors('group_id');

        $this->expectException(QueryException::class);
        MediaAsset::whereKey($asset)->update(['group_id' => null]);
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
        $this->postJson('/studio/media/uploads', ['group_id' => $this->mediaGroupId('video'), 'title' => 'Video', 'size' => 100, 'content_type' => 'video/mp4'])->assertStatus(503);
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
        $upload = $this->postJson('/studio/media/uploads', ['group_id' => $this->mediaGroupId('file'), 'title' => 'Slides.pdf', 'content_type' => 'application/pdf', 'size' => 100])->assertCreated()->assertJsonPath('headers.Content-Type', 'application/pdf');
        $id = $upload->json('asset.id');
        $upload->assertJsonMissingPath('asset.path');
        $this->postJson('/studio/media/uploads', ['group_id' => $this->mediaGroupId('file'), 'title' => 'Other.pdf', 'content_type' => 'application/pdf', 'size' => 100])->assertUnprocessable();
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

    public function test_remote_retry_reconciles_the_reserved_file_and_only_reuses_verified_bytes(): void
    {
        $state = $this->owner();
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Already on air']]);
        $initial = $state->fresh()->only('revision', 'snapshot', 'background', 'companion_cursor');
        $this->mock(R2MediaStorage::class, function ($mock): void {
            $mock->shouldReceive('configured')->andReturn(true);
            $mock->shouldReceive('upload')->twice()->andReturn(['url' => 'https://storage.example.test/put', 'headers' => []]);
            $mock->shouldReceive('verify')->times(3)->andReturn(false, true, true);
        });
        config(['media.library_limit_bytes' => 100]);
        $payload = ['group_id' => $this->mediaGroupId('file'), 'title' => 'Programme.pdf', 'content_type' => 'application/pdf', 'size' => 100, 'upload_request_id' => (string) Str::uuid()];

        $id = $this->postJson('/studio/media/uploads', $payload)->assertCreated()->json('asset.id');
        $this->postJson('/studio/media/uploads', [...$payload, 'size' => 99])->assertConflict();
        $this->postJson('/studio/media/uploads', $payload)->assertOk()->assertJsonPath('asset.id', $id)->assertJsonMissingPath('transferred');
        $this->postJson('/studio/media/uploads', $payload)->assertOk()->assertJsonPath('transferred', true)->assertJsonMissingPath('url');
        $version = $this->postJson("/studio/media/assets/$id/complete", ['pages' => 2])->assertOk()->assertJsonPath('metadata.pages', 2)->json('version');
        $this->postJson('/studio/media/uploads', $payload)->assertOk()->assertJsonPath('asset.version', $version)
            ->assertJsonPath('asset.id', $id)->assertJsonPath('asset.status', 'ready')->assertJsonMissingPath('url');
        $this->assertSame(1, MediaAsset::where('group_id', $payload['group_id'])->count());
        $this->assertSame($initial, $state->fresh()->only('revision', 'snapshot', 'background', 'companion_cursor'));
        $this->actingAs(User::factory()->create());
        $this->postJson('/studio/media/uploads', $payload)->assertUnprocessable();
        $this->postJson("/studio/media/assets/$id/complete", ['pages' => 2])->assertNotFound();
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

    public function test_media_groups_enforce_video_image_and_slideshow_types(): void
    {
        $this->owner();
        $video = $this->postJson('/studio/media/groups', ['name' => 'Videos', 'kind' => 'video'])->assertCreated()->json('id');
        $image = $this->postJson('/studio/media/groups', ['name' => 'Images', 'kind' => 'image'])->assertCreated()->json('id');
        $slides = $this->postJson('/studio/media/groups', ['name' => 'Slideshows', 'kind' => 'slideshow'])->assertCreated()->json('id');
        $photo = $this->postJson('/studio/media/assets', [...$this->link('image'), 'group_id' => $image])->assertCreated()->json('id');
        $this->postJson('/studio/media/assets', [...$this->link('image'), 'group_id' => $video])->assertUnprocessable();
        $this->postJson('/studio/media/assets', [...$this->link(), 'group_id' => $image])->assertUnprocessable();
        $this->postJson('/studio/media/assets', [...$this->link(), 'group_id' => $slides])->assertUnprocessable();
        $this->patchJson("/studio/media/assets/$photo/group", ['group_id' => $video])->assertUnprocessable();
        $data = ['group_id' => $this->mediaGroupId('slideshow'), 'title' => 'Announcements', 'images' => [$photo], 'interval' => 5, 'automatic' => true, 'loop' => true, 'transition' => 'cut'];
        $this->postJson('/studio/media/slideshows', [...$data, 'group_id' => $image])->assertUnprocessable();
        $this->postJson('/studio/media/slideshows', [...$data, 'group_id' => $video])->assertUnprocessable();
        $this->postJson('/studio/media/slideshows', [...$data, 'group_id' => $slides])->assertCreated();
        $this->mock(R2MediaStorage::class, function ($mock): void {
            $mock->shouldReceive('configured')->andReturn(true);
        });
        $this->postJson('/studio/media/uploads', ['title' => 'Wrong.png', 'content_type' => 'image/png', 'size' => 100, 'group_id' => $video])->assertUnprocessable();
    }

    public function test_existing_mixed_groups_split_without_changing_files_or_live_snapshots(): void
    {
        $state = $this->owner();
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Existing media', 'kind' => 'video']);
        $ids = [];
        foreach (['image', 'image', 'image', 'video', 'slideshow'] as $index => $kind) {
            $asset = MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => "Existing $index", 'kind' => $kind, 'source' => $kind === 'slideshow' ? 'slideshow' : 'r2', 'path' => "original/$index", 'metadata' => $kind === 'slideshow' ? ['image_ids' => [$ids[0]]] : []]);
            $ids[] = $asset->id;
        }
        $snapshot = ['id' => $ids[3], 'kind' => 'video', 'source' => 'r2', 'playback_id' => 'keep-the-live-copy', 'position' => 12];
        $state->update(['background' => $snapshot]);
        $storedSnapshot = $state->fresh()->background;
        $migration = require database_path('migrations/2026_12_06_200420_separate_media_groups_by_type.php');
        $migration->up();
        $this->assertSame(3, MediaGroup::where('user_id', auth()->id())->count());
        foreach (MediaGroup::where('user_id', auth()->id())->get() as $typedGroup) {
            foreach (MediaAsset::where('group_id', $typedGroup->id)->get() as $asset) {
                $this->assertTrue($asset->kind === $typedGroup->kind || ($typedGroup->kind === 'slideshow' && $asset->id === $ids[0]));
                $this->assertStringStartsWith('original/', $asset->path);
            }
        }
        $this->assertSame($storedSnapshot, $state->fresh()->background);
        $this->assertSame($ids, MediaAsset::orderBy('created_at')->orderBy('title')->pluck('id')->all());
        $migration->up();
        $this->assertSame(3, MediaGroup::where('user_id', auth()->id())->count());
    }

    public function test_preparing_media_keeps_live_content_and_limits_output_file_access(): void
    {
        $state = $this->owner();
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Keep me']]);
        $this->mock(R2MediaStorage::class, function ($mock): void {
            $mock->shouldReceive('playback')->andReturn('https://bucket.example.test/image');
        });
        $asset = MediaAsset::create(['group_id' => $this->mediaGroupId('image'), 'user_id' => auth()->id(), 'title' => 'Prepared image', 'kind' => 'image', 'source' => 'r2', 'status' => 'ready']);
        $other = MediaAsset::create(['group_id' => $this->mediaGroupId('image'), 'user_id' => auth()->id(), 'title' => 'Other image', 'kind' => 'image', 'source' => 'r2', 'status' => 'ready']);
        $prepared = $this->postJson('/studio/media/prepare', ['asset_id' => $asset->id])->assertOk()->assertJsonPath('background', null)->assertJsonPath('snapshot.body', 'Keep me')->assertJsonPath('prepared_media.id', $asset->id)->json('prepared_media.url');
        $this->get($prepared)->assertRedirect('https://bucket.example.test/image');
        $revision = $state->fresh()->revision;
        $this->getJson("/output/$state->output_token/state?revision=$revision")->assertOk()->assertJsonPath('unchanged', true)->assertJsonMissingPath('background')->assertJsonStructure(['server_time']);
        $this->getJson("/output/$state->output_token/state?revision=0")->assertOk()->assertJsonPath('prepared_media.id', $asset->id);
        $this->get("/output/$state->output_token/media/$other->id")->assertNotFound();
        $this->actingAs(User::factory()->create());
        $this->postJson('/studio/media/prepare', ['asset_id' => $asset->id])->assertNotFound();
    }

    public function test_slideshow_saves_order_and_live_copy_survives_edits_with_independent_controls(): void
    {
        $state = $this->owner();
        $ids = [];
        foreach (['One', 'Two', 'Three'] as $title) {
            $ids[] = $this->postJson('/studio/media/assets', ['group_id' => $this->mediaGroupId('image'), 'title' => $title, 'kind' => 'image', 'url' => 'https://media.example.test/'.$title.'.png'])->json('id');
        }
        $data = ['group_id' => $this->mediaGroupId('slideshow'), 'title' => 'Announcements', 'images' => $ids, 'interval' => 5, 'automatic' => true, 'loop' => false, 'transition' => 'zoom-dissolve'];
        $id = $this->postJson('/studio/media/slideshows', $data)->assertCreated()->assertJsonPath('metadata.image_ids', $ids)->json('id');
        $bg = $this->postJson('/studio/media/live', ['asset_id' => $id, 'playing' => true])->assertOk()->assertJsonCount(3, 'background.metadata.slides')->json('background');
        $this->assertSame('zoom-dissolve', $bg['metadata']['transition']);
        $this->putJson("/studio/media/slideshows/$id", [...$data, 'images' => array_reverse($ids), 'interval' => 10, 'transition' => 'push'])->assertOk()->assertJsonPath('metadata.transition', 'push');
        $this->assertSame('zoom-dissolve', $state->fresh()->background['metadata']['transition']);
        $this->assertSame($ids[0], $state->fresh()->background['metadata']['slides'][0]['id']);
        $this->patchJson('/studio/media/live', ['asset_id' => $id, 'playback_id' => $bg['playback_id'], 'action' => 'page', 'page' => 2, 'direction' => 'reverse'])->assertOk()->assertJsonPath('background.slide_direction', 'reverse')->assertJsonPath('background.position', 5);
        $this->patchJson('/studio/media/live', ['asset_id' => $id, 'playback_id' => $bg['playback_id'], 'action' => 'page', 'page' => 4])->assertUnprocessable();
        $this->patchJson('/studio/media/live', ['asset_id' => $id, 'playback_id' => $bg['playback_id'], 'action' => 'pause'])->assertOk()->assertJsonPath('background.playing', false);
        $this->deleteJson('/studio/media/assets/'.$ids[0])->assertConflict();
        $this->postJson('/studio/media/live', ['asset_id' => $id])->assertOk()->assertJsonPath('background.metadata.transition', 'push')->assertJsonPath('background.metadata.slides.0.id', $ids[2]);
        $this->patchJson('/studio/media/live', ['asset_id' => $id, 'playback_id' => $bg['playback_id'], 'action' => 'play'])->assertConflict();
    }

    public function test_slideshow_rejects_other_workspaces_duplicates_and_non_images(): void
    {
        $this->owner();
        $image = $this->postJson('/studio/media/assets', [...$this->link('image')])->json('id');
        $video = $this->postJson('/studio/media/assets', $this->link())->json('id');
        $data = ['group_id' => $this->mediaGroupId('slideshow'), 'title' => 'Slides', 'images' => [$image], 'interval' => 5, 'automatic' => false, 'loop' => true, 'transition' => 'cut'];
        $this->postJson('/studio/media/slideshows', [...$data, 'images' => [$image, $image]])->assertUnprocessable();
        $this->postJson('/studio/media/slideshows', [...$data, 'images' => [$video]])->assertUnprocessable();
        $this->postJson('/studio/media/slideshows', [...$data, 'images' => []])->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->postJson('/studio/media/slideshows', $data)->assertUnprocessable();
    }

    public function test_r2_urls_are_signed_without_uploading_through_php_or_exposing_the_secret(): void
    {
        config(['filesystems.disks.r2.key' => 'EXAMPLEACCESSKEY', 'filesystems.disks.r2.secret' => 'example-secret-never-in-a-url', 'filesystems.disks.r2.bucket' => 'test-media', 'filesystems.disks.r2.endpoint' => 'https://example.r2.cloudflarestorage.com']);
        Storage::forgetDisk('r2');
        $asset = new MediaAsset(['path' => 'cuepath/1/example.mp4', 'content_type' => 'video/mp4']);
        $signed = (new R2MediaStorage)->upload($asset);
        $this->assertStringContainsString('X-Amz-Signature=', $signed['url']);
        $this->assertStringNotContainsString('example-secret-never-in-a-url', $signed['url']);
        $this->assertStringStartsWith('https://example.r2.cloudflarestorage.com/test-media/cuepath/1/example.mp4?', $signed['url']);
        $this->assertArrayNotHasKey('Host', $signed['headers']);
    }

    public function test_file_group_deletion_requires_confirmation_and_a_current_count(): void
    {
        $this->owner();
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Documents', 'kind' => 'file']);
        $asset = MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => 'Document', 'kind' => 'pdf', 'source' => 'url', 'status' => 'ready']);
        $this->deleteJson('/studio/media/groups/'.$group->id)->assertUnprocessable();
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 0])->assertConflict();
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id, 'group_id' => $group->id, 'status' => 'ready']);
    }

    public function test_deleting_an_item_removes_only_that_item_and_preserves_its_group(): void
    {
        $this->owner();
        $disk = Storage::fake('r2');
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Documents', 'kind' => 'file']);
        $assets = [];
        foreach (['first.pdf', 'second.pdf'] as $path) {
            $disk->put($path, 'document');
            $assets[] = MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => $path, 'kind' => 'pdf', 'source' => 'r2', 'path' => $path, 'status' => 'ready']);
        }
        $this->deleteJson('/studio/media/assets/'.$assets[0]->id)->assertOk();
        $this->assertDatabaseMissing('media_assets', ['id' => $assets[0]->id]);
        $this->assertDatabaseHas('media_assets', ['id' => $assets[1]->id, 'group_id' => $group->id]);
        $this->assertDatabaseHas('media_groups', ['id' => $group->id]);
        $disk->assertMissing('first.pdf');
        $disk->assertExists('second.pdf');
    }

    public function test_group_deletion_checks_every_child_before_removing_any_file_and_preserves_live(): void
    {
        $state = $this->owner();
        $disk = Storage::fake('r2');
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Documents', 'kind' => 'file']);
        foreach (['first.pdf', 'second.pdf'] as $path) {
            $disk->put($path, 'document');
            $asset = MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => $path, 'kind' => 'pdf', 'source' => 'r2', 'path' => $path, 'status' => 'ready']);
        }
        $background = ['id' => $asset->id, 'kind' => 'pdf', 'playing' => true];
        $state->update(['background' => $background]);
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 2])->assertConflict();
        $this->assertSame($background, $state->fresh()->background);
        $this->assertSame(2, MediaAsset::where('group_id', $group->id)->where('status', 'ready')->count());
        $disk->assertExists(['first.pdf', 'second.pdf']);
    }

    public function test_group_cleanup_failure_keeps_remaining_items_attached_and_retry_does_not_resurrect_deleted_files(): void
    {
        $this->owner();
        $disk = Storage::fake('r2');
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Documents', 'kind' => 'file']);
        foreach (['first.pdf', 'second.pdf'] as $path) {
            $disk->put($path, 'document');
            MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => $path, 'kind' => 'pdf', 'source' => 'r2', 'path' => $path, 'status' => 'ready']);
        }
        $assets = MediaAsset::where('group_id', $group->id)->orderBy('id')->get();
        $fail = true;
        $storage = \Mockery::mock(FilesystemAdapter::class);
        $storage->shouldReceive('delete')->andReturnUsing(function (string $path) use ($disk, $assets, &$fail): bool {
            if ($path === $assets[1]->path && $fail) {
                return false;
            }

            return $disk->delete($path);
        });
        Storage::shouldReceive('disk')->with('r2')->andReturn($storage);
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 2])->assertStatus(503);
        $this->assertDatabaseMissing('media_assets', ['id' => $assets[0]->id]);
        $this->assertDatabaseHas('media_assets', ['id' => $assets[1]->id, 'group_id' => $group->id, 'status' => 'deleting']);
        $this->assertDatabaseHas('media_groups', ['id' => $group->id]);
        $disk->assertMissing($assets[0]->path);
        $disk->assertExists($assets[1]->path);
        $this->postJson('/studio/media/live', ['asset_id' => $assets[1]->id])->assertUnprocessable();
        $fail = false;
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 1])->assertOk();
        $this->assertDatabaseMissing('media_groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('media_assets', ['id' => $assets[1]->id]);
        $disk->assertMissing($assets[1]->path);
    }

    public function test_presentation_image_cleanup_can_be_retried_without_restoring_partly_deleted_assets_or_touching_other_decks(): void
    {
        $this->owner();
        $disk = Storage::fake('r2');
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Documents', 'kind' => 'file']);
        $asset = MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => 'Deck', 'kind' => 'presentation', 'source' => 'native', 'status' => 'ready', 'metadata' => ['assets' => ['first' => [], 'second' => []]]]);
        $prefix = 'workspaces/'.auth()->id().'/presentations/'.$asset->id;
        $disk->put($prefix.'/first', 'image');
        $disk->put($prefix.'/second', 'image');
        $disk->put('another-deck/first', 'shared-looking image');
        $fail = true;
        $storage = \Mockery::mock(FilesystemAdapter::class);
        $storage->shouldReceive('deleteDirectory')->with($prefix)->andReturnUsing(function (string $path) use ($disk, &$fail): bool {
            if ($fail) {
                $disk->delete($path.'/first');

                return false;
            }

            return $disk->deleteDirectory($path);
        });
        Storage::shouldReceive('disk')->with('r2')->andReturn($storage);
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 1])->assertStatus(503);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id, 'group_id' => $group->id, 'status' => 'deleting']);
        $disk->assertMissing($prefix.'/first');
        $disk->assertExists($prefix.'/second');
        $fail = false;
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 1])->assertOk();
        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);
        $disk->assertMissing($prefix.'/second');
        $disk->assertExists('another-deck/first');
    }

    public function test_group_deletion_preserves_images_used_by_another_saved_or_prepared_slideshow(): void
    {
        $state = $this->owner();
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Images', 'kind' => 'image']);
        $image = MediaAsset::create(['user_id' => auth()->id(), 'group_id' => $group->id, 'title' => 'Photo', 'kind' => 'image', 'source' => 'url', 'status' => 'ready']);
        $slideshow = MediaAsset::create(['group_id' => $this->mediaGroupId('slideshow'), 'user_id' => auth()->id(), 'title' => 'Saved slideshow', 'kind' => 'slideshow', 'source' => 'slideshow', 'status' => 'ready', 'metadata' => ['image_ids' => [$image->id]]]);
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 1])->assertConflict();
        $slideshow->delete();
        $state->update(['prepared_media' => ['id' => 'prepared-copy', 'metadata' => ['slides' => [['id' => $image->id]]]]]);
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 1])->assertConflict();
        $this->assertDatabaseHas('media_assets', ['id' => $image->id, 'group_id' => $group->id, 'status' => 'ready']);
    }

    public function test_inconsistent_child_ownership_blocks_the_entire_group_before_any_status_changes(): void
    {
        $this->owner();
        $group = MediaGroup::create(['user_id' => auth()->id(), 'name' => 'Documents', 'kind' => 'file']);
        $other = User::factory()->create();
        $asset = MediaAsset::create(['user_id' => $other->id, 'group_id' => $group->id, 'title' => 'Other workspace', 'kind' => 'pdf', 'source' => 'url', 'status' => 'ready']);
        $this->deleteJson('/studio/media/groups/'.$group->id, ['delete_items' => true, 'expected_count' => 1])->assertConflict();
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id, 'group_id' => $group->id, 'status' => 'ready']);
    }
}
