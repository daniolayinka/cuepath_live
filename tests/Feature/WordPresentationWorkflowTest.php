<?php

namespace Tests\Feature;

use App\DocumentPages;
use App\Events\LiveStateChanged;
use App\Jobs\ConvertWordSlides;
use App\Models\LogoAsset;
use App\Models\MediaAsset;
use App\Models\MediaGroup;
use App\Models\StudioState;
use App\Models\User;
use App\R2MediaStorage;
use App\WordPresentation;
use App\WordSlideDocument;
use App\WorkspaceAccess;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class WordPresentationWorkflowTest extends TestCase
{
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.enforce' => true, 'queue.default' => 'sync', 'word-slides.queue_connection' => 'database', 'filesystems.disks.r2.key' => 'test', 'filesystems.disks.r2.secret' => 'test', 'filesystems.disks.r2.bucket' => 'test', 'filesystems.disks.r2.endpoint' => 'https://storage.example.test']);
        Storage::fake('r2');
        Event::fake([LiveStateChanged::class]);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
            } else {
                File::delete($path);
            }
        }
        parent::tearDown();
    }

    private function file(bool $image = true, bool $unsupported = false, ?string $imageBytes = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'word-presentation-test-');
        $this->temporaryFiles[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $paragraph = fn (string $text, ?int $heading = null): string => '<w:p>'.($heading ? '<w:pPr><w:outlineLvl w:val="'.($heading - 1).'"/></w:pPr>' : '').'<w:r><w:t>'.$text.'</w:t></w:r></w:p>';
        $body = $paragraph('Evidence for action', 1).$paragraph('First section', 2).$paragraph('A subheading', 3).$paragraph('Keep this wording.');
        if ($image) {
            $body .= '<w:p><w:r><w:drawing><wp:inline><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><a:blip r:embed="rId1"/></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
            $zip->addFromString('word/_rels/document.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/picture.png"/></Relationships>');
            $zip->addFromString('word/media/picture.png', $imageBytes ?? base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII='));
        }
        if ($unsupported) {
            $body .= '<w:tbl><w:tr><w:tc>'.$paragraph('Do not silently omit this table').'</w:tc></w:tr></w:tbl>';
        }
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"><w:body>'.$body.'</w:body></w:document>');
        $zip->close();

        return new UploadedFile($path, 'briefing.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    private function begin(User $user, ?UploadedFile $file = null): MediaAsset
    {
        $group = MediaGroup::create(['user_id' => $user->workspaceId(), 'name' => 'Briefings', 'kind' => 'file']);
        $response = $this->actingAs($user)->postJson('/studio/word-slides', ['document' => $file ?? $this->file(), 'group_id' => $group->id, 'template' => 'signal', 'appearance' => 'dark', 'primary' => '#123456', 'accent' => '#abcdef'])->assertAccepted();
        $asset = MediaAsset::findOrFail($response->json('id'));
        $this->temporaryFiles[] = storage_path('app/private/word-slides/'.$asset->id);

        return $asset;
    }

    private function convert(MediaAsset $asset): MediaAsset
    {
        (new ConvertWordSlides($asset->id, $asset->user_id))->handle(app(WordSlideDocument::class), app(WordPresentation::class));

        return $asset->fresh();
    }

    private function save(MediaAsset $asset): MediaAsset
    {
        $metadata = $asset->metadata;
        $this->putJson('/studio/word-slides/'.$asset->id, collect($metadata)->only(['title', 'template', 'appearance', 'primary', 'accent', 'slides'])->all())->assertOk()->assertJsonPath('status', 'ready');

        return $asset->fresh();
    }

    public function test_conversion_is_queued_preserves_heading_rules_removes_source_and_requires_review(): void
    {
        $user = User::factory()->create(['paid_until' => now()->addMonth()]);
        $state = StudioState::forUser($user);
        $asset = $this->begin($user);
        $this->assertDatabaseHas('jobs', ['queue' => 'documents']);
        $this->assertSame('processing', $asset->status);
        $this->postJson('/studio/media/live', ['asset_id' => $asset->id])->assertUnprocessable();
        $asset = $this->convert($asset);
        $this->assertSame('review', $asset->status);
        $this->getJson('/studio/media')->assertOk()->assertJsonPath('assets.0.metadata.native_summary', true)->assertJsonMissingPath('assets.0.metadata.slides');
        $this->getJson('/studio/word-slides/'.$asset->id)->assertOk()->assertJsonCount(2, 'metadata.slides');
        $this->assertSame('Evidence for action', $asset->metadata['title']);
        $this->assertSame(['Evidence for action', 'First section'], array_column($asset->metadata['slides'], 'title'));
        $this->assertSame(3, $asset->metadata['slides'][1]['blocks'][0]['heading']);
        $this->assertDirectoryDoesNotExist(storage_path('app/private/word-slides/'.$asset->id));
        $this->assertCount(1, Storage::disk('r2')->allFiles());
        $this->assertGreaterThan(0, app(WorkspaceAccess::class)->usedStorage($user));
        $this->assertNull($state->fresh()->background);
        $asset = $this->save($asset);
        $this->postJson('/studio/media/live', ['asset_id' => $asset->id, 'page' => 2])->assertOk()->assertJsonPath('background.kind', 'presentation');
        $this->deleteJson('/studio/media/assets/'.$asset->id)->assertConflict();
        $snapshot = $state->fresh()->background;
        $this->putJson('/studio/word-slides/'.$asset->id, [...collect($asset->metadata)->only(['title', 'template', 'appearance', 'primary', 'accent', 'slides'])->all(), 'appearance' => 'light'])->assertOk();
        $this->assertSame($snapshot, $state->fresh()->background);
        $this->assertStringContainsString('/output/', $state->fresh()->livePayload()['background']['metadata']['assets'][array_key_first($asset->metadata['assets'])]['url']);
        $this->deleteJson('/studio/media/live')->assertOk();
        $this->deleteJson('/studio/media/assets/'.$asset->id)->assertOk();
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_starter_notes_are_private_and_shared_by_split_slides(): void
    {
        $path = public_path('cuepath-word-slide-starter.docx');
        $user = User::factory()->create(['paid_until' => now()->addMonth()]);
        $asset = $this->convert($this->begin($user, new UploadedFile($path, 'starter.docx', null, null, true)));
        $this->assertSame('review', $asset->status);
        $this->assertSame('From Word to slides', $asset->metadata['title']);
        $this->assertSame(['From Word to slides', 'Give each slide one idea', 'Show the next steps'], array_column($asset->metadata['slides'], 'title'));
        $this->assertSame('Add detail under the heading', $asset->metadata['slides'][1]['blocks'][1]['runs'][0]['text']);
        $section = array_key_first($asset->presenter_notes);
        $this->assertStringStartsWith('Pause here', $asset->presenter_notes[$section]);
        $this->assertStringNotContainsString('Pause here', json_encode($asset->metadata));
        $design = collect($asset->metadata)->only(['title', 'template', 'appearance', 'primary', 'accent'])->all();
        $source = collect($asset->metadata['slides'])->firstWhere('section_id', $section);
        $slides = [];
        for ($index = 0; $index < 5; $index++) {
            $slides[] = [...$source, 'id' => (string) Str::uuid()];
        }
        $this->putJson('/studio/word-slides/'.$asset->id, [...$design, 'slides' => $slides, 'presenter_notes' => [$section => 'Private cue for all five pages']])->assertOk();
        $this->postJson('/studio/media/live', ['asset_id' => $asset->id, 'page' => 3])->assertOk();
        $state = $this->getJson('/studio/companion/state')->assertOk()->json();
        $this->assertSame('Private cue for all five pages', $state['presenter_notes'][$section]);
        $this->assertSame(array_fill(0, 5, $section), array_column($state['live']['background']['metadata']['slides'], 'section_id'));
        $this->assertStringNotContainsString('Private cue', json_encode($state['live']));
        $this->assertStringNotContainsString('Private cue', json_encode($state['assets']));
        $this->expectException(ValidationException::class);
        app(DocumentPages::class)->docx($path);
    }

    public function test_unsupported_content_fails_without_retaining_source_or_image_files(): void
    {
        $user = User::factory()->create(['paid_until' => now()->addMonth()]);
        $asset = $this->convert($this->begin($user, $this->file(unsupported: true)));
        $this->assertSame('failed', $asset->status);
        $this->assertStringContainsString('Tables', $asset->metadata['error']);
        $this->assertDirectoryDoesNotExist(storage_path('app/private/word-slides/'.$asset->id));
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_sync_queue_and_free_plan_cannot_start_and_foreign_groups_are_rejected(): void
    {
        $user = User::factory()->create(['paid_until' => now()->addMonth()]);
        $group = MediaGroup::create(['user_id' => $user->id, 'name' => 'Owner', 'kind' => 'file']);
        $data = ['document' => $this->file(false), 'group_id' => $group->id, 'template' => 'signal', 'appearance' => 'light', 'primary' => '#123456', 'accent' => '#abcdef'];
        config(['word-slides.queue_connection' => 'sync']);
        $this->actingAs($user)->postJson('/studio/word-slides', $data)->assertStatus(503);
        config(['word-slides.queue_connection' => 'database']);
        $this->actingAs(User::factory()->create())->postJson('/studio/word-slides', $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['paid_until' => now()->addMonth()]))->postJson('/studio/word-slides', $data)->assertUnprocessable();
        $this->assertSame(0, MediaAsset::count());
    }

    public function test_embedded_images_above_two_megabytes_fail_even_in_a_small_compressed_docx(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $source = $this->file(imageBytes: str_repeat('x', 2097153));
        $this->assertLessThan(10485760, $source->getSize());
        $asset = $this->convert($this->begin($owner, $source));
        $this->assertSame('failed', $asset->status);
        $this->assertStringContainsString('size limit', $asset->metadata['error']);
        $this->assertDirectoryDoesNotExist(storage_path('app/private/word-slides/'.$asset->id));
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_image_optimisation_bounds_storage_and_preserves_aspect_ratio(): void
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP optimisation is unavailable.');
        }
        $bitmap = imagecreatetruecolor(3000, 1500);
        for ($row = 0; $row < 1500; $row++) {
            $colour = imagecolorallocate($bitmap, $row % 256, intdiv($row, 6) % 256, 120);
            imageline($bitmap, 0, $row, 2999, $row, $colour);
        }
        ob_start();
        imagepng($bitmap, null, 1);
        $bytes = ob_get_clean();
        imagedestroy($bitmap);
        $this->assertLessThanOrEqual(2097152, strlen($bytes));
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $source = $this->file(imageBytes: $bytes);
        $asset = $this->begin($owner, $source);
        $started = hrtime(true);
        $usage = getrusage();
        $asset = $this->convert($asset);
        $finished = getrusage();
        $this->assertSame('review', $asset->status);
        $image = array_values($asset->metadata['assets'])[0];
        $this->assertSame('image/webp', $image['mime']);
        $this->assertSame(1920, $image['width']);
        $this->assertSame(960, $image['height']);
        $this->assertLessThan(strlen($bytes), $image['size']);
        $this->assertCount(1, Storage::disk('r2')->allFiles());
        $this->assertSame($asset->size, app(WorkspaceAccess::class)->usedStorage($owner));
        if ($report = getenv('WORD_SLIDES_RESOURCE_REPORT')) {
            $cpu = fn (array $value): float => $value['ru_utime.tv_sec'] + $value['ru_utime.tv_usec'] / 1000000 + $value['ru_stime.tv_sec'] + $value['ru_stime.tv_usec'] / 1000000;
            File::put($report, json_encode(['fixture' => 'synthetic 3000x1500 PNG, one document image, fake R2', 'docx_bytes' => $source->getSize(), 'original_image_bytes' => strlen($bytes), 'stored_image_bytes' => $image['size'], 'total_saved_bytes' => $asset->size, 'conversion_ms' => (hrtime(true) - $started) / 1000000, 'conversion_cpu_seconds' => $cpu($finished) - $cpu($usage), 'whole_test_php_peak_bytes' => memory_get_peak_usage(true)], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        }
    }

    public function test_cancelling_a_queued_conversion_removes_the_source_and_worker_cannot_recreate_it(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $asset = $this->begin($owner);
        $this->deleteJson('/studio/media/assets/'.$asset->id)->assertOk();
        $this->assertDirectoryDoesNotExist(storage_path('app/private/word-slides/'.$asset->id));
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'documents', '--once' => true, '--stop-when-empty' => true, '--timeout' => 60])->assertSuccessful();
        $this->assertNull($asset->fresh());
        $this->assertSame([], Storage::disk('r2')->allFiles());
    }

    public function test_shared_database_lock_delays_conversion_without_deleting_its_source(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $asset = $this->begin($owner);
        $lock = Cache::store('database')->lock('word-slides.conversion', 75);
        $this->assertTrue($lock->get());
        try {
            $queued = \Mockery::mock(Job::class);
            $queued->shouldReceive('release')->once()->with(10);
            $job = new ConvertWordSlides($asset->id, $asset->user_id);
            $job->setJob($queued);
            $job->handle(app(WordSlideDocument::class), app(WordPresentation::class));
            $this->assertSame('processing', $asset->fresh()->status);
            $this->assertFileExists(storage_path('app/private/word-slides/'.$asset->id.'/source.docx'));
            $this->assertSame([], Storage::disk('r2')->allFiles());
        } finally {
            $lock->release();
        }
        $this->assertSame('review', $this->convert($asset)->status);
    }

    public function test_word_database_queue_performs_conversion_while_app_default_stays_synchronous(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $asset = $this->begin($owner);
        $this->assertSame('processing', $asset->status);
        $this->assertSame('sync', config('queue.default'));
        $this->assertDatabaseHas('jobs', ['queue' => 'documents']);
        $job = new ConvertWordSlides($asset->id, $asset->user_id);
        $this->assertSame('database', $job->connection);
        $this->assertSame('documents', $job->queue);
        $started = hrtime(true);
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'documents', '--once' => true, '--stop-when-empty' => true, '--timeout' => 60])->assertSuccessful();
        $this->assertSame('review', $asset->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame('sync', config('queue.default'));
        $this->assertDirectoryDoesNotExist(storage_path('app/private/word-slides/'.$asset->id));
        $this->assertLessThan(60000, (hrtime(true) - $started) / 1000000);
    }

    public function test_invalid_word_connections_cannot_fall_back_to_the_app_queue(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $group = MediaGroup::create(['user_id' => $owner->id, 'name' => 'Documents', 'kind' => 'file']);
        $data = ['document' => $this->file(false), 'group_id' => $group->id, 'template' => 'signal', 'appearance' => 'light', 'primary' => '#123456', 'accent' => '#abcdef'];
        foreach (['sync', 'missing-connection', 'null', 'deferred', 'background'] as $connection) {
            config(['word-slides.queue_connection' => $connection]);
            $this->actingAs($owner)->postJson('/studio/word-slides', $data)->assertStatus(503);
        }
        $this->assertSame('sync', config('queue.default'));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('media_assets', 0);
    }

    public function test_image_access_is_scoped_to_workspace_and_committed_output_snapshot(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $asset = $this->save($this->convert($this->begin($owner)));
        $ref = array_key_first($asset->metadata['assets']);
        $state = StudioState::forUser($owner);
        $url = '/output/'.$state->output_token.'/word-slides/'.$asset->id.'/images/'.$ref;
        $this->get($url)->assertNotFound();
        $this->postJson('/studio/media/live', ['asset_id' => $asset->id])->assertOk();
        $this->mock(R2MediaStorage::class, function ($mock) use ($asset, $ref): void {
            $mock->shouldReceive('playback')->once()->withArgs(fn (MediaAsset $image): bool => $image->path === 'workspaces/'.$asset->user_id.'/presentations/'.$asset->id.'/'.$ref)->andReturn('https://storage.example.test/image');
        });
        $this->get($url)->assertRedirect('https://storage.example.test/image');
        $other = User::factory()->create(['paid_until' => now()->addMonth()]);
        $this->actingAs($other)->getJson('/studio/word-slides/'.$asset->id)->assertNotFound();
        $this->get('/studio/word-slides/'.$asset->id.'/images/'.$ref)->assertNotFound();
        $otherState = StudioState::forUser($other);
        $this->get('/output/'.$otherState->output_token.'/word-slides/'.$asset->id.'/images/'.$ref)->assertNotFound();
        $this->actingAs($owner)->deleteJson('/studio/media/live')->assertOk();
    }

    public function test_upload_limit_and_abandoned_conversion_cleanup(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $group = MediaGroup::create(['user_id' => $owner->id, 'name' => 'Docs', 'kind' => 'file']);
        $this->actingAs($owner)->postJson('/studio/word-slides', ['document' => UploadedFile::fake()->create('oversize.docx', 10241), 'group_id' => $group->id, 'template' => 'signal', 'appearance' => 'light', 'primary' => '#123456', 'accent' => '#abcdef'])->assertUnprocessable();
        $asset = $this->begin($owner, $this->file(false));
        $asset->forceFill(['updated_at' => now()->subHours(25)])->save();
        $this->artisan('word-slides:cleanup')->assertSuccessful();
        $this->assertSame('failed', $asset->fresh()->status);
        $this->assertDirectoryDoesNotExist(storage_path('app/private/word-slides/'.$asset->id));
        $this->assertSame(0, $asset->fresh()->size);
    }

    public function test_presentations_leave_the_logo_to_the_studio_overlay_including_legacy_decks(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth()]);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $logo = LogoAsset::create(['user_id' => $owner->id, 'name' => 'Brand', 'path' => 'logos/brand.png']);
        $state = StudioState::forUser($owner);
        $state->update(['branding' => [...StudioState::defaultBranding(), 'logo_id' => $logo->id]]);
        $this->actingAs($member)->getJson('/studio/word-slides/branding')->assertOk()->assertJsonMissingPath('logo_id')->assertJsonMissingPath('logo_url');
        $asset = $this->convert($this->begin($owner, $this->file(false)));
        $asset = $this->save($asset);
        $this->postJson('/studio/media/live', ['asset_id' => $asset->id])->assertOk();
        $snapshot = $state->fresh()->background;
        $this->assertArrayNotHasKey('logo_url', $asset->metadata);
        $asset->update(['metadata' => [...$asset->metadata, 'logo_id' => $logo->id, 'logo_url' => $logo->url]]);
        $this->getJson('/studio/word-slides/'.$asset->id)->assertOk()->assertJsonMissingPath('metadata.logo_url');
        $this->putJson('/studio/word-slides/'.$asset->id, [...collect($asset->metadata)->only(['title', 'template', 'appearance', 'primary', 'accent', 'slides'])->all(), 'refresh_logo' => true])->assertOk()->assertJsonMissingPath('metadata.logo_id');
        $this->assertArrayNotHasKey('logo_url', $asset->fresh()->metadata);
        $this->assertSame($snapshot, $state->fresh()->background);
    }
}
