<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BibleWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['services.bible.key' => 'test-private-key', 'services.bible.base_url' => 'https://rest.api.bible']);
        Http::preventStrayRequests();
        Event::fake([LiveStateChanged::class]);
    }

    private function owner(): StudioState
    {
        $this->actingAs(User::factory()->create());

        return StudioState::factory()->create();
    }

    private function selection(): array
    {
        return ['translation' => 'NIV', 'book' => 'JHN', 'chapter' => 'JHN.3', 'verses' => [2, 1], 'config' => ['layout' => 'full', 'background' => '#172239', 'foreground' => '#FFFFFF', 'accent' => '#B89A5A', 'logo_id' => null, 'font_size' => 86]];
    }

    private function fakeSource(bool $failChapter = false, bool $attribution = true): void
    {
        Http::fake(function ($request) use ($failChapter, $attribution) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/v1/bibles') {
                return Http::response(['data' => [['id' => '78a9f6124f344018-01', 'name' => 'New International Version'], ['id' => '63097d2a0a2f7db3-01', 'name' => 'New King James Version'], ['id' => 'd6e14a625393b4da-01', 'name' => 'New Living Translation'], ['id' => 'unrequested', 'name' => 'Another translation']]]);
            }
            if (str_ends_with($path, '/books')) {
                return Http::response(['data' => [['id' => 'JHN', 'name' => 'John', 'chapters' => [['id' => 'JHN.intro', 'number' => 'intro'], ['id' => 'JHN.3', 'number' => '3']]]]]);
            }
            if ($failChapter) {
                return Http::response(['message' => 'Private upstream error'], 403);
            }
            // Invented fixture text, not licensed scripture.
            $content = [];
            for ($number = 1; $number <= 8; $number++) {
                $content[] = ['type' => 'tag', 'name' => 'para', 'items' => [['type' => 'tag', 'name' => 'verse-span', 'attrs' => ['verseId' => 'JHN.3.'.$number], 'items' => [['type' => 'text', 'text' => 'Fixture verse '.$number.'. '], ['type' => 'tag', 'name' => 'char', 'items' => [['type' => 'text', 'text' => 'Read-only source words.']]], ['type' => 'tag', 'name' => 'note', 'items' => [['type' => 'text', 'text' => 'Omit footnote.']]]]]]];
            }

            $content[] = ['type' => 'tag', 'name' => 'para', 'items' => [['type' => 'text', 'attrs' => ['verseId' => 'JHN.3.8'], 'text' => 'Second paragraph.']]];

            return Http::response(['data' => ['reference' => 'John 3', 'copyright' => $attribution ? '© Test translation. Fixture only.' : '', 'content' => $content], 'meta' => ['fumsToken' => $attribution ? 'fixture-view-token' : null]]);
        });
    }

    public function test_bible_endpoints_require_authentication(): void
    {
        $this->getJson('/studio/bible/translations')->assertUnauthorized();
        $this->getJson('/studio/bible/books?translation=NIV')->assertUnauthorized();
        $this->getJson('/studio/bible/chapter')->assertUnauthorized();
        $this->postJson('/studio/bible/preview', $this->selection())->assertUnauthorized();
        $this->postJson('/studio/bible/live', $this->selection())->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_catalogue_only_exposes_requested_versions_and_caches_using_private_credentials(): void
    {
        $this->owner();
        $this->fakeSource();
        $this->getJson('/studio/bible/translations')->assertOk()->assertJsonCount(3)->assertJsonPath('0.code', 'NIV')->assertJsonPath('2.code', 'NLT')->assertDontSee('test-private-key');
        $this->getJson('/studio/bible/translations')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'test-private-key') && ! str_contains($request->url(), 'test-private-key'));
        config(['services.bible.key' => 'different-test-private-key']);
        $this->getJson('/studio/bible/translations')->assertOk();
        Http::assertSentCount(2);
        $this->getJson('/studio/bible/books?translation=OTHER')->assertUnprocessable();
    }

    public function test_chapters_are_served_from_cache_for_fourteen_days_then_refetched(): void
    {
        $this->owner();
        $this->fakeSource();
        $url = '/studio/bible/chapter?translation=NIV&book=JHN&chapter=JHN.3';

        $this->getJson($url)->assertOk()->assertJsonCount(8, 'verses');
        Http::assertSentCount(2);

        $this->travel(13)->days();
        $this->getJson($url)->assertOk()->assertJsonPath('fums_token', 'fixture-view-token');
        $this->postJson('/studio/bible/preview', $this->selection())->assertOk();
        Http::assertSentCount(2);

        $this->travel(1)->days();
        $this->travel(1)->seconds();
        $this->getJson($url)->assertOk()->assertJsonCount(8, 'verses');
        Http::assertSentCount(4);
    }

    public function test_chapter_text_is_read_only_and_preview_does_not_modify_live_or_create_items(): void
    {
        $state = $this->owner();
        $before = $state->snapshot;
        $this->fakeSource();
        $this->getJson('/studio/bible/books?translation=NIV')->assertOk()->assertJsonCount(1, '0.chapters')->assertJsonPath('0.chapters.0.number', 3);
        $this->getJson('/studio/bible/chapter?translation=NIV&book=JHN&chapter=JHN.3')->assertOk()->assertJsonCount(8, 'verses')->assertJsonPath('verses.0.text', 'Fixture verse 1. Read-only source words.')->assertJsonPath('verses.7.text', 'Fixture verse 8. Read-only source words. Second paragraph.')->assertDontSee('Omit footnote');
        $this->postJson('/studio/bible/preview', $this->selection())->assertOk()->assertJsonCount(1, 'slides')->assertJsonPath('slides.0.body', "1 Fixture verse 1. Read-only source words.\n2 Fixture verse 2. Read-only source words.")->assertJsonPath('slides.0.reference', 'John 3:1–2 · NIV')->assertJsonPath('slides.0.copyright', '© Test translation. Fixture only.')->assertJsonPath('slides.0.fums_token', 'fixture-view-token');
        $this->assertSame($before, $state->fresh()->snapshot);
        $this->assertDatabaseCount('graphic_items', 0);
        Event::assertNotDispatched(LiveStateChanged::class);
        Http::assertSentCount(2);
    }

    public function test_publish_uses_canonical_source_and_preserves_live_on_invalid_selection(): void
    {
        $state = $this->owner();
        $this->fakeSource();
        $body = $this->selection();
        $this->postJson('/studio/bible/live', $body)->assertOk()->assertJsonPath('snapshot.kind', 'bible')->assertJsonPath('snapshot.reference', 'John 3:1–2 · NIV');
        $published = $state->fresh()->snapshot;
        foreach ([['body' => 'Injected scripture'], ['verses' => [199]], ['verses' => [1, 1]], ['verses' => []], ['slide_index' => 100], ['book' => 'XXX'], ['chapter' => 'JHN.999'], ['config' => [...$body['config'], 'body' => 'Injected scripture']]] as $invalid) {
            $this->postJson('/studio/bible/live', [...$body, ...$invalid])->assertUnprocessable();
            $this->assertSame($published, $state->fresh()->snapshot);
        }
        $this->postJson('/studio/items', ['kind' => 'bible'])->assertUnprocessable();
        $this->assertDatabaseCount('graphic_items', 0);
        Event::assertDispatchedTimes(LiveStateChanged::class, 1);
    }

    public function test_long_selections_paginate_at_verse_boundaries_and_allow_noncontiguous_ranges(): void
    {
        $this->owner();
        $this->fakeSource();
        $body = $this->selection();
        $body['verses'] = range(1, 8);
        $body['config']['layout'] = 'quarter';
        $slides = $this->postJson('/studio/bible/preview', $body)->assertOk()->json('slides');
        $this->assertGreaterThan(1, count($slides));
        $combined = implode("\n", array_column($slides, 'body'));
        foreach (range(1, 8) as $number) {
            $this->assertSame(1, substr_count($combined, 'Fixture verse '.$number.'.'));
        }
        $last = count($slides) - 1;
        $this->postJson('/studio/bible/live', [...$body, 'slide_index' => $last])->assertOk()->assertJsonPath('snapshot.body', $slides[$last]['body']);
        $body['config']['layout'] = 'full';
        $this->postJson('/studio/bible/preview', [...$body, 'verses' => [4, 1, 2]])->assertOk()->assertJsonPath('slides.0.reference', 'John 3:1–2, 4 · NIV');
    }

    public function test_missing_attribution_prevents_display_and_keeps_live_unchanged(): void
    {
        $state = $this->owner();
        $before = $state->snapshot;
        $this->fakeSource(attribution: false);
        $this->postJson('/studio/bible/preview', $this->selection())->assertStatus(503);
        $this->postJson('/studio/bible/live', $this->selection())->assertStatus(503);
        $this->assertSame($before, $state->fresh()->snapshot);
        Event::assertNotDispatched(LiveStateChanged::class);
    }

    public function test_service_errors_never_leak_private_details_or_replace_live(): void
    {
        $state = $this->owner();
        $before = $state->snapshot;
        $this->fakeSource(true);
        $this->postJson('/studio/bible/live', $this->selection())->assertStatus(503)->assertDontSee('test-private-key')->assertDontSee('Private upstream error');
        $this->assertSame($before, $state->fresh()->snapshot);
        Cache::flush();
        config(['services.bible.key' => null]);
        $this->getJson('/studio/bible/translations')->assertStatus(503)->assertJsonPath('message', 'Bible access has not been configured.');
        config(['services.bible.key' => 'test-private-key', 'services.bible.base_url' => 'https://example.com']);
        $this->getJson('/studio/bible/translations')->assertStatus(503);
        Event::assertNotDispatched(LiveStateChanged::class);
    }

    public function test_bible_typography_preserves_read_only_scripture_and_published_style(): void
    {
        $this->owner();
        $this->fakeSource();
        $selection = $this->selection();
        $selection['config'] = [...$selection['config'], 'bold' => false, 'italic' => true, 'text_align' => 'right'];
        $this->postJson('/studio/bible/preview', $selection)->assertOk()->assertJsonPath('slides.0.italic', true)->assertJsonPath('slides.0.text_align', 'right');
        $this->postJson('/studio/bible/live', $selection)->assertOk()->assertJsonPath('snapshot.bold', false)->assertJsonPath('snapshot.italic', true)->assertJsonPath('snapshot.text_align', 'right');
        $selection['config']['text_align'] = 'invalid';
        $this->postJson('/studio/bible/live', $selection)->assertUnprocessable();
    }
}
