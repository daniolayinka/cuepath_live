<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class OperatorEnhancementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Event::fake([LiveStateChanged::class]);
    }

    public function test_reordering_names_preserves_ids_and_does_not_change_live(): void
    {
        $this->actingAs(User::factory()->create());
        $state = StudioState::factory()->create();
        $body = GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
        $body['config']['template'] = 'plain';
        $body['people'] = [['id' => (string) Str::uuid(), 'name' => 'First speaker'], ['id' => (string) Str::uuid(), 'name' => 'Second speaker']];
        $id = $this->postJson('/studio/items', $body)->assertCreated()->json('id');
        $this->postJson('/studio/live', [...$body, 'person_index' => 1])->assertOk()->assertJsonPath('snapshot.name', 'Second speaker');
        $before = $state->fresh()->livePayload();
        $body['people'] = array_reverse($body['people']);
        $this->putJson('/studio/items/'.$id, $body)->assertOk()->assertJsonPath('people.0.id', $body['people'][0]['id']);
        $this->assertSame($before, $state->fresh()->livePayload());
        $this->postJson('/studio/live', [...$body, 'person_index' => 0])->assertOk()->assertJsonPath('snapshot.name', 'Second speaker');
        $body['people'][1]['id'] = $body['people'][0]['id'];
        $this->putJson('/studio/items/'.$id, $body)->assertUnprocessable();
    }

    public function test_lyrics_reordering_preserves_slide_ids_and_canonicalizes_text(): void
    {
        $this->actingAs(User::factory()->create());
        $state = StudioState::factory()->create();
        $body = GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
        $body['kind'] = 'song';
        $body['config']['layout'] = 'full';
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $body['sections'] = [['id' => $first, 'label' => 'Slide 1', 'text' => 'First lyric'], ['id' => $second, 'label' => 'Slide 2', 'text' => 'Second lyric']];
        $body['lyrics'] = "First lyric\n\nSecond lyric";
        $id = $this->postJson('/studio/items', $body)->assertCreated()->assertJsonPath('sections.0.id', $first)->json('id');
        $this->postJson('/studio/live', [...$body, 'section_index' => 1])->assertOk()->assertJsonPath('snapshot.body', 'First lyric');
        $before = $state->fresh()->livePayload();
        $body['lyrics'] = "Second lyric\n\nFirst lyric";
        $this->putJson('/studio/items/'.$id, $body)->assertOk()->assertJsonPath('sections.0.id', $second)->assertJsonPath('sections.1.id', $first)->assertJsonPath('sections.0.label', 'Slide 1');
        $this->assertSame($before, $state->fresh()->livePayload());
        $this->postJson('/studio/live', [...$body, 'section_index' => 2])->assertOk()->assertJsonPath('snapshot.body', 'First lyric');
    }

    public function test_projector_uses_the_live_snapshot_and_rotation_invalidates_its_old_link(): void
    {
        $state = StudioState::factory()->create();
        $old = $state->output_token;
        $this->get('/projector/'.$old)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn (AssertableInertia $page) => $page->component('Projector')->where('initial.revision', $state->fresh()->revision)->etc());
        $this->get('/projector/'.str_repeat('x', 64))->assertNotFound();
        $this->actingAs(User::factory()->create());
        $new = $this->postJson('/studio/output/regenerate')->assertOk()->json('token');
        $this->get('/projector/'.$old)->assertNotFound();
        $this->get('/projector/'.$new)->assertOk();
    }

    public function test_graphic_typography_is_saved_and_published_for_all_editable_kinds(): void
    {
        $this->actingAs(User::factory()->create());
        StudioState::factory()->create();
        foreach (['lower_third', 'excerpt', 'song'] as $kind) {
            $body = GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
            $body['kind'] = $kind;
            $body['config'] = [...$body['config'], 'template' => 'plain', 'layout' => $kind === 'lower_third' ? 'lower' : 'full', 'name' => 'Speaker', 'body' => 'Spoken words.', 'bold' => false, 'italic' => true, 'text_align' => 'right'];
            $body['sections'] = $kind === 'song' ? [['label' => 'Slide 1', 'text' => 'Song words.']] : [];
            $this->postJson('/studio/items', $body)->assertCreated()->assertJsonPath('config.italic', true)->assertJsonPath('config.text_align', 'right');
            $this->postJson('/studio/live', $body)->assertOk()->assertJsonPath('snapshot.bold', false)->assertJsonPath('snapshot.italic', true)->assertJsonPath('snapshot.text_align', 'right');
            $body['config']['text_align'] = 'invalid';
            $this->postJson('/studio/items', $body)->assertUnprocessable();
        }
    }
}
