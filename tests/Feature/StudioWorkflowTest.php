<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\LogoAsset;
use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StudioWorkflowTest extends TestCase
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

    private function graphic(): array
    {
        return GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
    }

    public function test_retry_after_lost_save_acknowledgement_reconciles_the_original_item(): void
    {
        $state = $this->owner();
        $headers = ['X-Studio-Save' => (string) Str::uuid()];
        $body = $this->graphic();
        $id = $this->postJson('/studio/items', $body, $headers)->assertCreated()->json('id');
        $this->postJson('/studio/items', $body, $headers)->assertOk()->assertJsonPath('id', $id);
        $this->postJson('/studio/items', [...$body, 'title' => 'Revised'], $headers)->assertConflict();
        $this->assertDatabaseCount('graphic_items', 1);
        $this->assertDatabaseCount('studio_save_receipts', 1);
        $this->assertSame($state->revision, $state->fresh()->revision);
        $this->actingAs(User::factory()->create());
        $receiptUrl = '/studio/save-receipts/'.$headers['X-Studio-Save'];
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['confirmed' => false]);
        $second = $this->postJson('/studio/items', $body, $headers)->assertCreated()->json('id');
        $this->assertNotSame($id, $second);
        $this->getJson($receiptUrl)->assertOk()->assertExactJson(['confirmed' => true]);
    }

    public function test_independent_logo_overlay_is_scoped_persisted_and_filtered(): void
    {
        $state = $this->owner();
        $logo = LogoAsset::create(['name' => 'Overlay', 'path' => 'logos/overlay.png']);
        $lower = ['kind' => 'lower_third', 'template' => 'logo', 'logo_url' => '/original.png'];
        $state->update(['snapshot' => $lower]);
        $data = ['enabled' => true, 'logo_id' => $logo->id, 'corner' => 'bottom-right', 'avoid_ticker' => true];
        $this->putJson('/studio/branding/overlay', [...$data, 'logo_id' => null])->assertUnprocessable();
        $this->putJson('/studio/branding/overlay', $data)->assertOk()->assertJsonPath('logo_overlay.url', $logo->url)->assertJsonPath('snapshot', $lower);
        $this->getJson("/output/$state->output_token/state")->assertOk()->assertJsonPath('logo_overlay.corner', 'bottom-right');
        $this->putJson('/studio/branding/overlay', [...$data, 'enabled' => false])->assertOk()->assertJsonPath('logo_overlay.enabled', false)->assertJsonPath('snapshot', $lower);
        $this->actingAs(User::factory()->create());
        $this->putJson('/studio/branding/overlay', $data)->assertUnprocessable();
        config(['billing.enforce' => true]);
        $this->putJson('/studio/branding/overlay', $data)->assertForbidden();
        $this->getJson("/output/$state->output_token/state")->assertOk()->assertJsonPath('logo_overlay', null);
    }

    public function test_preview_composition_publishes_text_and_its_image_together(): void
    {
        $state = $this->owner();
        $image = $this->postJson('/studio/media/assets', ['group_id' => $this->mediaGroupId('image'), 'title' => 'Stage image', 'kind' => 'image', 'url' => 'https://media.example.test/stage.jpg'])->assertCreated()->json('id');
        $body = $this->graphic();
        $body['composition'] = ['background' => ['asset_id' => $image, 'fit' => 'cover'], 'text_style' => ['transparent' => true, 'layout' => 'lower']];
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('background.id', $image)->assertJsonPath('background.fit', 'cover')->assertJsonPath('snapshot.transparent', true)->assertJsonPath('snapshot.layout', 'lower');
        $revision = $state->fresh()->revision;
        $body['composition'] = ['background' => null, 'clear_text' => true];
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('background', null)->assertJsonPath('snapshot', null)->assertJsonPath('revision', $revision + 1);
    }

    public function test_composition_can_resize_background_and_clear_ticker_without_losing_text_or_playback(): void
    {
        $state = $this->owner();
        $video = $this->postJson('/studio/media/assets', ['group_id' => $this->mediaGroupId('video'), 'title' => 'Live background', 'kind' => 'video', 'url' => 'https://media.example.test/live.mp4'])->assertCreated()->json('id');
        $published = $this->postJson('/studio/media/live', ['asset_id' => $video, 'playing' => true, 'fit' => 'contain'])->assertOk()->json();
        $ticker = ['name' => 'Notices', 'messages' => []];
        $state->fresh()->update(['ticker' => $ticker]);
        $body = $this->graphic();
        $this->postJson('/studio/live', [...$body, 'composition' => ['background_fit' => 'cover', 'clear_ticker' => false]])->assertOk()->assertJsonPath('background.fit', 'cover')->assertJsonPath('ticker.name', 'Notices');
        $this->assertEquals($ticker, $state->fresh()->ticker);
        $this->postJson('/studio/live', [...$body, 'composition' => ['background_fit' => 'contain', 'clear_ticker' => true]])->assertOk()->assertJsonPath('ticker', null)->assertJsonPath('background.id', $video)->assertJsonPath('background.fit', 'contain')->assertJsonPath('background.playing', true)->assertJsonPath('background.playback_id', $published['background']['playback_id'])->assertJsonPath('snapshot.name', $body['config']['name']);
        $this->assertNull($state->fresh()->ticker);
        $before = $state->fresh()->only('snapshot', 'background', 'ticker', 'revision');
        foreach ([['background_fit' => 'stretch'], ['clear_ticker' => 'invalid']] as $composition) {
            $this->postJson('/studio/live', [...$body, 'composition' => $composition])->assertUnprocessable();
            $this->assertEquals($before, $state->fresh()->only('snapshot', 'background', 'ticker', 'revision'));
        }
    }

    public function test_unavailable_or_foreign_preview_images_leave_live_composition_unchanged(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $this->postJson('/studio/live', $body)->assertOk();
        $before = $state->fresh()->only('snapshot', 'background', 'revision');
        $owner = auth()->user();
        $this->actingAs(User::factory()->create());
        $foreign = $this->postJson('/studio/media/assets', ['group_id' => $this->mediaGroupId('image'), 'title' => 'Private image', 'kind' => 'image', 'url' => 'https://media.example.test/private.jpg'])->assertCreated()->json('id');
        $this->actingAs($owner);
        foreach ([$foreign, (string) Str::uuid()] as $image) {
            $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['asset_id' => $image, 'fit' => 'contain'], 'clear_text' => true]])->assertNotFound();
            $this->assertEquals($before, $state->fresh()->only('snapshot', 'background', 'revision'));
        }
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['asset_id' => $foreign, 'fit' => 'invalid']]])->assertUnprocessable();
        $this->assertEquals($before, $state->fresh()->only('snapshot', 'background', 'revision'));
    }

    public function test_file_and_slideshow_backgrounds_can_replace_and_clear_the_preview_composition(): void
    {
        $state = $this->owner();
        $document = MediaAsset::create(['group_id' => $this->mediaGroupId('file'), 'user_id' => auth()->id(), 'title' => 'Guide', 'kind' => 'docx', 'source' => 'r2', 'status' => 'ready', 'metadata' => ['pages' => 3, 'page_texts' => ['One', 'Two', 'Three']]]);
        $body = $this->graphic();
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['asset_id' => $document->id, 'fit' => 'contain', 'page' => 2]]])->assertOk()->assertJsonPath('background.id', $document->id)->assertJsonPath('background.page', 2);
        $before = $state->fresh()->only('background', 'snapshot', 'revision');
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['asset_id' => $document->id, 'fit' => 'contain', 'page' => 4]]])->assertUnprocessable();
        $this->assertEquals($before, $state->fresh()->only('background', 'snapshot', 'revision'));
        $image = $this->postJson('/studio/media/assets', ['group_id' => $this->mediaGroupId('image'), 'title' => 'Slide', 'kind' => 'image', 'url' => 'https://media.example.test/slide.jpg'])->assertCreated()->json('id');
        $slideshow = $this->postJson('/studio/media/slideshows', ['group_id' => $this->mediaGroupId('slideshow'), 'title' => 'Slides', 'images' => [$image], 'interval' => 8, 'automatic' => true, 'loop' => true, 'transition' => 'fade'])->assertCreated()->json('id');
        $composition = ['background' => ['asset_id' => $slideshow, 'fit' => 'cover', 'playing' => true, 'position' => 5]];
        $result = $this->postJson('/studio/live', [...$body, 'composition' => $composition])->assertOk()->assertJsonPath('background.id', $slideshow)->assertJsonPath('background.metadata.slides.0.id', $image)->json();
        $this->postJson('/studio/live', [...$body, 'composition' => $composition])->assertOk()->assertJsonPath('background.playback_id', $result['background']['playback_id'])->assertJsonPath('background.anchor_at', $result['background']['anchor_at']);
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => null]])->assertOk()->assertJsonPath('background', null);
        $foreign = User::factory()->create();
        $document->update(['user_id' => $foreign->id]);
        $this->postJson('/studio/live', [...$body, 'composition' => ['background' => ['asset_id' => $document->id, 'fit' => 'contain']]])->assertNotFound();
        $this->assertNull($state->fresh()->background);
    }

    public function test_group_content_and_bookmarks_are_independent_of_appearance_and_output(): void
    {
        $state = $this->owner();
        $owner = auth()->user();
        foreach (['excerpt', 'lower_third'] as $kind) {
            $body = [...$this->graphic(), 'kind' => $kind, 'title' => 'Original group'];
            $body['config']['layout'] = $kind === 'excerpt' ? 'full' : 'lower';
            $body[$kind === 'excerpt' ? 'excerpts' : 'people'] = [];
            $item = $this->postJson('/studio/items', $body)->assertCreated()->json();
            $before = $state->fresh()->only(['snapshot', 'revision']);
            $body['title'] = 'Edited group';
            $body['config']['font_size'] = 70;
            $body[$kind === 'excerpt' ? 'excerpts' : 'people'] = [$kind === 'excerpt' ? ['id' => (string) Str::uuid(), 'body' => 'Saved words', 'reference' => 'Reference'] : ['id' => (string) Str::uuid(), 'name' => 'Speaker', 'subtitle' => 'Title']];
            $this->patchJson('/studio/items/'.$item['id'].'/group-content', $body)->assertOk()->assertJsonPath('title', 'Edited group')->assertJsonPath('config.font_size', $item['config']['font_size']);
            $this->putJson('/studio/items/'.$item['id'].'/bookmark', ['bookmarked' => true])->assertOk();
            $this->assertEquals($before, $state->fresh()->only(['snapshot', 'revision']));
            $this->actingAs(User::factory()->create());
            $this->patchJson('/studio/items/'.$item['id'].'/group-content', $body)->assertNotFound();
            $this->putJson('/studio/items/'.$item['id'].'/bookmark', ['bookmarked' => true])->assertNotFound();
            $this->actingAs($owner);
        }
    }

    public function test_appearance_saves_preserve_song_text_and_live_output(): void
    {
        $state = $this->owner();
        $body = [...$this->graphic(), 'kind' => 'song', 'title' => 'Original song', 'lyrics' => 'Original words'];
        $body['config']['layout'] = 'full';
        $song = $this->postJson('/studio/items', $body)->assertCreated()->json();
        $before = $state->fresh()->only(['snapshot', 'revision']);
        $body['title'] = 'Stale title';
        $body['lyrics'] = 'Stale lyrics';
        $body['config']['font_size'] = 70;
        $this->patchJson('/studio/items/'.$song['id'].'/appearance', $body)->assertOk()
            ->assertJsonPath('title', 'Original song')->assertJsonPath('lyrics', 'Original words')->assertJsonPath('config.font_size', 70);
        $this->assertEquals($before, $state->fresh()->only(['snapshot', 'revision']));
        $body['config']['font_size'] = 900;
        $this->patchJson('/studio/items/'.$song['id'].'/appearance', $body)->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $body['config']['font_size'] = 70;
        $this->patchJson('/studio/items/'.$song['id'].'/appearance', $body)->assertNotFound();
    }

    public function test_text_only_song_edits_preserve_design_and_live_output(): void
    {
        $state = $this->owner();
        $body = [...$this->graphic(), 'kind' => 'song', 'title' => 'Original song', 'artist' => 'Choir', 'lyrics' => 'Original verse'];
        $body['config']['layout'] = 'full';
        $song = $this->postJson('/studio/items', $body)->assertCreated()->json();
        $before = $state->fresh()->only(['snapshot', 'revision', 'background', 'ticker']);
        $this->patchJson('/studio/items/'.$song['id'].'/content', ['title' => 'Revised song', 'artist' => 'New choir', 'lyrics' => "First line\r\nSecond line\r\n\r\nNew slide"])
            ->assertOk()->assertJsonPath('title', 'Revised song')->assertJsonPath('artist', 'New choir')
            ->assertJsonPath('config', fn ($config) => collect($config)->sortKeys()->all() === collect($song['config'])->sortKeys()->all())->assertJsonCount(2, 'sections')
            ->assertJsonPath('sections.0.text', "First line\nSecond line")->assertJsonPath('sections.1.text', 'New slide');
        $this->assertEquals($before, $state->fresh()->only(['snapshot', 'revision', 'background', 'ticker']));
        Event::assertNotDispatched(LiveStateChanged::class);
        $this->patchJson('/studio/items/'.$song['id'].'/content', ['title' => 'Changed', 'lyrics' => 'Words', 'config' => $song['config']])->assertUnprocessable();
        $this->patchJson('/studio/items/'.$song['id'].'/content', ['title' => 'Changed', 'lyrics' => str_repeat("Words\n\n", 101)])->assertUnprocessable();
        $this->assertDatabaseHas('graphic_items', ['id' => $song['id'], 'title' => 'Revised song']);
    }

    public function test_text_only_song_editing_requires_the_workspace_and_song_type(): void
    {
        $this->owner();
        $body = [...$this->graphic(), 'kind' => 'song', 'lyrics' => 'Words'];
        $body['config']['layout'] = 'full';
        $song = $this->postJson('/studio/items', $body)->assertCreated()->json('id');
        $other = GraphicItem::factory()->create();
        $body = ['title' => 'Changed', 'artist' => '', 'lyrics' => 'New words'];
        $this->patchJson('/studio/items/'.$other->id.'/content', $body)->assertNotFound();
        $this->actingAs(User::factory()->create());
        $this->patchJson('/studio/items/'.$song.'/content', $body)->assertNotFound();
    }

    public function test_seeding_keeps_first_owner_registration_available(): void
    {
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('studio_states', 0);
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->component('Auth')->where('setup', true)->etc());
    }

    public function test_blank_lines_build_song_slides_and_only_the_title_slide_shows_artist(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'song';
        $body['title'] = 'A song of hope';
        $body['artist'] = 'Studio Choir';
        $body['config']['layout'] = 'quarter';
        $body['lyrics'] = "First line\r\nSecond line\r\n \t\r\n\r\nNext verse\r\nLast line";
        $id = $this->postJson('/studio/items', $body)->assertCreated()->assertJsonCount(2, 'sections')->assertJsonPath('sections.0.text', "First line\nSecond line")->assertJsonPath('sections.1.text', "Next verse\nLast line")->json('id');
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.body', 'A song of hope')->assertJsonPath('snapshot.reference', 'Studio Choir');
        $published = $state->fresh()->snapshot;
        $body['artist'] = 'Another Artist';
        $this->putJson('/studio/items/'.$id, $body)->assertOk();
        $this->assertEquals($published, $state->fresh()->snapshot);
        $this->postJson('/studio/live', [...$body, 'section_index' => 1])->assertOk()->assertJsonPath('snapshot.body', "First line\nSecond line")->assertJsonPath('snapshot.reference', '');
        $this->postJson('/studio/live', [...$body, 'section_index' => 2])->assertOk()->assertJsonPath('snapshot.body', "Next verse\nLast line")->assertJsonPath('snapshot.reference', '');
        $this->assertDatabaseHas('graphic_items', ['id' => $id, 'artist' => 'Another Artist']);
    }

    public function test_song_slide_validation_does_not_replace_live(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'song';
        $body['config']['layout'] = 'full';
        $body['lyrics'] = '';
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.body', $body['title'])->assertJsonPath('snapshot.reference', '');
        $published = $state->fresh()->snapshot;
        $this->postJson('/studio/live', [...$body, 'section_index' => 1])->assertUnprocessable();
        $this->postJson('/studio/live', [...$body, 'section_index' => 101])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'lyrics' => ['invalid']])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'artist' => str_repeat('x', 151)])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'lyrics' => str_repeat('x', 1201)])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'lyrics' => implode("\n\n", array_fill(0, 101, 'A slide'))])->assertUnprocessable();
        $body['lyrics'] = implode("\n\n", array_fill(0, 100, 'A slide'));
        $this->postJson('/studio/live', [...$body, 'section_index' => 100])->assertOk()->assertJsonPath('snapshot.body', 'A slide');
        $this->assertSame('song', $state->fresh()->snapshot['kind']);
    }

    public function test_existing_song_text_and_design_survive_the_lyrics_upgrade(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'song';
        $body['config']['layout'] = 'full';
        $body['sections'] = [['label' => 'Verse 1', 'text' => "First line\nSecond line\n\nNext verse"], ['label' => 'Chorus', 'text' => 'A chorus']];
        $legacy = GraphicItem::create($body);
        $original = $legacy->only('id', 'title', 'config', 'sections', 'people', 'excerpts');
        $updatedAt = $legacy->getRawOriginal('updated_at');
        $this->postJson('/studio/live', $body)->assertOk();
        $published = $state->fresh()->snapshot;
        $migration = require database_path('migrations/2026_11_28_235811_add_lyrics_and_artist_to_graphic_items_table.php');
        $migration->down();
        $migration->up();
        $upgraded = $legacy->fresh();
        $this->assertEquals($original, $upgraded->only('id', 'title', 'config', 'sections', 'people', 'excerpts'));
        $this->assertSame($updatedAt, $upgraded->getRawOriginal('updated_at'));
        $this->assertSame("First line\nSecond line\n\nNext verse\n\nA chorus", $upgraded->lyrics);
        $this->assertNull($upgraded->artist);
        $this->assertEquals($published, $state->fresh()->snapshot);
    }

    public function test_excerpt_groups_publish_one_selection_and_keep_live_independent_of_saved_edits(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'excerpt';
        $body['title'] = 'Sunday Excerpts';
        $body['config']['layout'] = 'left';
        $body['excerpts'] = [['body' => 'The Lord our God', 'reference' => 'Brendy Mba'], ['body' => 'Serve with gladness', 'reference' => 'Psalm 100:2']];
        $body['excerpt_index'] = 1;
        $id = $this->postJson('/studio/items', $body)->assertCreated()->assertJsonCount(2, 'excerpts')->json('id');
        $this->assertNull($state->fresh()->snapshot);
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.body', 'Serve with gladness')->assertJsonPath('snapshot.reference', 'Psalm 100:2')->assertJsonPath('snapshot.layout', 'left')->assertJsonMissingPath('snapshot.excerpts');
        $published = $state->fresh()->snapshot;
        $body['excerpts'][1]['body'] = 'A revised excerpt';
        $this->putJson('/studio/items/'.$id, $body)->assertOk();
        $this->assertEquals($published, $state->fresh()->snapshot);
        array_splice($body['excerpts'], 0, 1);
        $this->putJson('/studio/items/'.$id, $body)->assertOk()->assertJsonCount(1, 'excerpts');
        $this->assertEquals($published, $state->fresh()->snapshot);
        $this->postJson('/studio/live', $body)->assertUnprocessable();
        $body['excerpt_index'] = 0;
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.body', 'A revised excerpt');
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.title', 'Sunday Excerpts')->has('items.0.excerpts', 1)->etc());
    }

    public function test_empty_or_invalid_excerpt_lists_do_not_replace_live(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'excerpt';
        $body['config']['layout'] = 'full';
        $body['excerpts'] = [['body' => 'An excerpt without a reference', 'reference' => null]];
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.reference', '');
        $published = $state->fresh()->snapshot;
        $this->postJson('/studio/live', [...$body, 'excerpts' => []])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'excerpts' => [['body' => ' ']]])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'excerpts' => [['body' => str_repeat('x', 1201)]]])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'excerpts' => array_fill(0, 101, ['body' => 'An excerpt'])])->assertUnprocessable();
        $this->postJson('/studio/items', [...$this->graphic(), 'excerpts' => $body['excerpts']])->assertUnprocessable();
        $this->assertEquals($published, $state->fresh()->snapshot);
    }

    public function test_existing_excerpts_keep_their_text_attribution_and_design_during_upgrade(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'excerpt';
        $body['title'] = 'Sunday Excerpts';
        $body['config'] = [...$body['config'], 'layout' => 'left', 'body' => "The Lord\nour God", 'reference' => '- Brendy Mba'];
        $legacy = GraphicItem::create($body);
        $original = $legacy->only('id', 'title', 'config', 'sections', 'people');
        $updatedAt = $legacy->getRawOriginal('updated_at');
        $this->postJson('/studio/live', $body)->assertOk();
        $published = $state->fresh()->snapshot;
        $migration = require database_path('migrations/2026_11_28_232806_add_excerpts_to_graphic_items_table.php');
        $migration->down();
        $migration->up();
        $upgraded = $legacy->fresh();
        $this->assertEquals($original, $upgraded->only('id', 'title', 'config', 'sections', 'people'));
        $this->assertSame($updatedAt, $upgraded->getRawOriginal('updated_at'));
        $this->assertSame([['body' => "The Lord\nour God", 'reference' => '- Brendy Mba']], $upgraded->excerpts);
        $this->assertEquals($published, $state->fresh()->snapshot);
    }

    public function test_groups_keep_multiple_names_and_publish_only_the_selected_person(): void
    {
        $state = $this->owner();
        $body = [...$this->graphic(), 'title' => 'Sundays', 'people' => [
            ['name' => 'Brendy Mba', 'subtitle' => 'Senior Elder'],
            ['name' => 'Carol Ndukwe', 'subtitle' => 'Minister'],
            ['name' => 'Pastor Bukcle', 'subtitle' => ''],
        ], 'person_index' => 1];
        $id = $this->postJson('/studio/items', $body)->assertCreated()->assertJsonCount(3, 'people')->json('id');
        $this->assertNull($state->fresh()->snapshot);
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.name', 'Carol Ndukwe')->assertJsonPath('snapshot.subtitle', 'Minister')->assertJsonMissingPath('snapshot.people');
        $published = $state->fresh()->snapshot;
        $body['people'][0]['subtitle'] = 'Elder';
        $body['config']['background'] = '#112233';
        $this->putJson('/studio/items/'.$id, $body)->assertOk()->assertJsonPath('people.0.subtitle', 'Elder');
        $this->assertEquals($published, $state->fresh()->snapshot);
        array_splice($body['people'], 1, 1);
        $this->putJson('/studio/items/'.$id, $body)->assertOk()->assertJsonCount(2, 'people');
        $this->assertEquals($published, $state->fresh()->snapshot);
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.name', 'Pastor Bukcle')->assertJsonPath('snapshot.background', '#112233');
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.title', 'Sundays')->has('items.0.people', 2)->etc());
    }

    public function test_invalid_or_missing_group_names_cannot_replace_live(): void
    {
        $state = $this->owner();
        $body = [...$this->graphic(), 'people' => [['name' => 'Carol Ndukwe', 'subtitle' => null]]];
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.subtitle', '');
        $published = $state->fresh()->snapshot;
        $this->postJson('/studio/live', [...$body, 'person_index' => 1])->assertUnprocessable();
        $this->postJson('/studio/live', [...$body, 'people' => []])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'people' => [['name' => ' ']]])->assertUnprocessable();
        $this->postJson('/studio/items', [...$body, 'people' => array_fill(0, 101, ['name' => 'Person'])])->assertUnprocessable();
        $body['kind'] = 'excerpt';
        $body['config']['layout'] = 'full';
        $this->postJson('/studio/items', $body)->assertUnprocessable();
        $this->assertEquals($published, $state->fresh()->snapshot);
    }

    public function test_existing_lower_thirds_keep_their_name_and_design_during_the_group_upgrade(): void
    {
        $state = $this->owner();
        $legacy = GraphicItem::factory()->create(['title' => 'Sundays']);
        $original = $legacy->only('id', 'title', 'config', 'sections');
        $updatedAt = $legacy->getRawOriginal('updated_at');
        $this->postJson('/studio/live', $legacy->only('kind', 'title', 'config', 'sections'))->assertOk();
        $published = $state->fresh()->snapshot;
        $migration = require database_path('migrations/2026_11_28_230508_add_people_to_graphic_items_table.php');
        $migration->down();
        $migration->up();
        $upgraded = $legacy->fresh();
        $this->assertEquals($original, $upgraded->only('id', 'title', 'config', 'sections'));
        $this->assertSame($updatedAt, $upgraded->getRawOriginal('updated_at'));
        $this->assertSame([['name' => $legacy->config['name'], 'subtitle' => $legacy->config['subtitle']]], $upgraded->people);
        $this->assertEquals($published, $state->fresh()->snapshot);
    }

    public function test_only_the_first_owner_can_register_and_guests_cannot_edit(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->postJson('/studio/live', $this->graphic())->assertUnauthorized();
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->component('Auth')->where('setup', true)->etc());
        $credentials = ['name' => 'Studio Owner', 'email' => 'owner@example.test', 'password' => 'Long-local-password!', 'password_confirmation' => 'Long-local-password!'];
        $this->post('/setup', $credentials)->assertRedirect('/');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('studio_states', 1);
        $this->post('/setup', [...$credentials, 'email' => 'second@example.test'])->assertForbidden();
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'Long-local-password!'])->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');
        $this->withUnencryptedCookie('cuepath_layout', 'mobile')->post('/login', $credentials)->assertRedirect('/companion');
        $this->withUnencryptedCookie('cuepath_layout', 'desktop')->withHeader('Sec-CH-UA-Mobile', '?1')->get('/login')->assertRedirect('/');
    }

    public function test_preview_edits_and_deletion_never_mutate_the_published_snapshot(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $id = $this->postJson('/studio/items', $body)->assertCreated()->json('id');
        $this->assertNull($state->fresh()->snapshot);
        $published = $this->postJson('/studio/live', $body)->assertOk()->json('snapshot');
        $body['config']['name'] = 'A different name';
        $this->putJson('/studio/items/'.$id, $body)->assertOk();
        $this->assertEquals($published, $state->fresh()->snapshot);
        $this->deleteJson('/studio/items/'.$id)->assertOk();
        $this->getJson('/output/'.$state->output_token.'/state')->assertJsonPath('snapshot.name', $published['name']);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->component('Studio')->where('live.snapshot.name', $published['name'])->etc());
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.name', 'A different name')->assertJsonPath('revision', 2);
        $this->deleteJson('/studio/live')->assertOk()->assertJsonPath('snapshot', null)->assertJsonPath('revision', 3);
    }

    public function test_all_layouts_publish_and_songs_publish_only_the_selected_section(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $body['kind'] = 'excerpt';
        $body['config']['body'] = 'The message for this moment.';
        foreach (['full', 'left', 'right', 'quarter'] as $layout) {
            $body['config']['layout'] = $layout;
            $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.layout', $layout);
        }
        $body['kind'] = 'song';
        $this->putJson('/studio/worship-background', ['source' => 'bible', 'background' => '#678123'])->assertOk();
        $body['title'] = 'An original song';
        $body['sections'] = [['label' => 'Verse 1', 'text' => 'Verse words'], ['label' => 'Chorus', 'text' => "Chorus line one\nChorus line two"]];
        $body['section_index'] = 1;
        foreach (['full', 'left', 'right', 'quarter'] as $layout) {
            $body['config']['layout'] = $layout;
            $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.layout', $layout)->assertJsonPath('snapshot.background', '#678123')->assertJsonPath('snapshot.body', "Chorus line one\nChorus line two")->assertJsonPath('snapshot.reference', '')->assertJsonMissingPath('sections');
        }
        $body['section_index'] = 99;
        $this->postJson('/studio/live', $body)->assertUnprocessable();
        $this->assertSame('song', $state->fresh()->snapshot['kind']);
    }

    public function test_invalid_inputs_and_empty_content_are_rejected_without_touching_live(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $this->postJson('/studio/live', $body)->assertOk();
        $body['config']['background'] = 'url(https://evil.example)';
        $this->postJson('/studio/live', $body)->assertUnprocessable();
        $body = $this->graphic();
        $body['config']['layout'] = 'left';
        $this->postJson('/studio/live', $body)->assertUnprocessable();
        $body = $this->graphic();
        $body['config']['name'] = '';
        $this->postJson('/studio/live', $body)->assertUnprocessable();
        $body = $this->graphic();
        $body['config']['logo_id'] = 999;
        $this->postJson('/studio/live', $body)->assertUnprocessable();
        $this->assertSame(1, $state->fresh()->revision);
    }

    public function test_logo_upload_and_snapshot_use_only_managed_image_assets(): void
    {
        $this->owner();
        Storage::fake('public');
        $asset = $this->postJson('/studio/logos', ['logo' => UploadedFile::fake()->image('logo.png', 300, 200)])->assertCreated()->json();
        Storage::disk('public')->assertExists($asset['path']);
        $body = $this->graphic();
        $body['config']['template'] = 'logo';
        $this->patchJson('/studio/branding', ['logo_id' => $asset['id']])->assertOk();
        $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.logo_url', $asset['url']);
        $this->postJson('/studio/logos', ['logo' => UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml')])->assertUnprocessable();
    }

    public function test_personal_photo_upload_and_removal_are_independent_of_workspace_logos(): void
    {
        Storage::fake('local');
        $state = $this->owner();
        $owner = auth()->user();
        $member = User::factory()->create(['account_owner_id' => $owner->id, 'google_photo_url' => 'https://lh3.googleusercontent.com/example']);
        $branding = $state->branding;
        $this->actingAs($member)->post('/profile/photo', ['photo' => UploadedFile::fake()->image('portrait.jpg')])
            ->assertOk()->assertJsonPath('has_uploaded_photo', true);
        $path = $member->fresh()->profile_photo_path;
        Storage::disk('local')->assertExists($path);
        $this->actingAs($member->fresh())->get('/profile/photo')->assertOk();
        $this->actingAs($owner)->get('/profile/photo')->assertNotFound();
        $this->assertNull($owner->fresh()->profilePhotoUrl());
        $this->actingAs($member)->deleteJson('/profile/photo')->assertOk()
            ->assertJsonPath('profile_photo_url', $member->google_photo_url)->assertJsonPath('has_uploaded_photo', false);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame($branding, $state->fresh()->branding);
        $this->assertDatabaseCount('logo_assets', 0);
    }

    public function test_workspace_logo_is_shared_by_songs_and_lower_thirds_until_explicitly_cleared(): void
    {
        $state = $this->owner();
        $before = $state->branding;
        $owner = auth()->user();
        $first = LogoAsset::create(['name' => 'First', 'path' => 'logos/first.png']);
        $second = LogoAsset::create(['name' => 'Second', 'path' => 'logos/second.png']);
        $song = [...$this->graphic(), 'kind' => 'song', 'lyrics' => 'Verse one'];
        $song['config']['layout'] = 'full';
        $song['config']['logo_id'] = $first->id;
        $this->postJson('/studio/live', $song)->assertOk()->assertJsonPath('snapshot.logo_url', null);
        $onAir = $state->fresh()->snapshot;
        $this->patchJson('/studio/branding', ['logo_id' => $second->id])->assertOk()->assertJsonPath('branding.logo_id', $second->id);
        $this->assertSame($onAir, $state->fresh()->snapshot);
        $this->assertEquals([...$before, 'logo_id' => $second->id], $state->fresh()->branding);
        $this->patchJson('/studio/branding', ['target' => 'profile', 'logo_id' => $first->id])->assertUnprocessable();
        foreach ([$song, [...$song, 'title' => 'Another song'], $this->graphic()] as $graphic) {
            $this->postJson('/studio/live', $graphic)->assertOk()->assertJsonPath('snapshot.logo_url', $second->url);
        }
        $this->actingAs(User::factory()->create());
        $this->patchJson('/studio/branding', ['logo_id' => $second->id])->assertUnprocessable();
        $this->postJson('/studio/live', $this->graphic())->assertOk()->assertJsonPath('snapshot.logo_url', null);
        $this->actingAs($owner);
        $this->patchJson('/studio/branding', ['logo_id' => null])->assertOk();
        $this->assertSame($second->url, $state->fresh()->snapshot['logo_url']);
        $this->postJson('/studio/live', $song)->assertOk()->assertJsonPath('snapshot.logo_url', null);
    }

    public function test_regeneration_revokes_the_old_url_and_channel_without_leaking_the_new_token(): void
    {
        $state = $this->owner();
        $old = $state->output_token;
        $this->postJson('/studio/live', $this->graphic())->assertOk();
        $new = $this->postJson('/studio/output/regenerate')->assertOk()->json('token');
        $this->assertNotSame($old, $new);
        $this->get('/output/'.$old)->assertNotFound();
        $this->getJson('/output/'.$old.'/state')->assertNotFound();
        $this->getJson('/output/'.$new.'/state')->assertOk()->assertJsonPath('revision', 2)->assertJsonMissingPath('output_token')->assertJsonMissingPath('branding');
        Event::assertDispatched(LiveStateChanged::class, fn ($event) => $event->revoked && $event->token === $old && $event->broadcastWith() === [] && $event->broadcastAs() === 'output.revoked');
    }

    public function test_branding_changes_do_not_restyle_live_content_and_fade_is_saved(): void
    {
        $state = $this->owner();
        $body = $this->graphic();
        $this->postJson('/studio/live', $body)->assertOk();
        $branding = [...StudioState::defaultBranding(), 'background' => '#112233', 'fade_ms' => 650, 'reduced_motion' => false];
        $this->putJson('/studio/branding', $branding)->assertOk()->assertJsonPath('fade_ms', 650);
        $this->assertSame($body['config']['background'], $state->fresh()->snapshot['background']);
        $this->assertSame('#112233', $state->fresh()->branding['background']);
    }
}
