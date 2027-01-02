<?php

namespace Tests\Feature;

use App\BibleApi;
use App\Events\LiveStateChanged;
use App\Models\StudioState;
use App\Models\User;
use App\YouVersionBible;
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
        config(['services.bible.base_url' => 'https://bible.helloao.org/api', 'services.bible.youversion_key' => null]);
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
        return ['translation' => 'BSB', 'book' => 'JHN', 'chapter' => 'JHN.3', 'verses' => [2, 1], 'config' => ['layout' => 'full', 'background' => '#172239', 'foreground' => '#FFFFFF', 'accent' => '#B89A5A', 'logo_id' => null, 'font_size' => 86]];
    }

    private function fakeSource(bool $failChapter = false, bool $attribution = true, bool $omitKjvSecond = false): void
    {
        $versions = [];
        foreach (BibleApi::VERSIONS as $code => $id) {
            $versions[] = ['id' => $id, 'name' => $code === 'BSB' ? 'Berean Standard Bible' : $code, 'license' => ['publicDomain' => $attribution, 'commercialUse' => $attribution ? 'allowed' : 'not-allowed']];
        }
        Http::fake(function ($request) use ($failChapter, $versions, $omitKjvSecond) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/api/available_translations.json') {
                return Http::response(['translations' => [...$versions, ['id' => 'unrequested', 'name' => 'Another translation']]]);
            }
            $translation = collect($versions)->firstWhere('id', explode('/', $path)[2]);
            if (str_ends_with($path, '/books.json')) {
                return Http::response(['translation' => $translation, 'books' => [['id' => 'JHN', 'name' => 'John', 'numberOfChapters' => 3]]]);
            }
            if ($failChapter) {
                return Http::response(['message' => 'Private upstream error'], 403);
            }
            $content = [['type' => 'heading', 'text' => 'Omit heading']];
            for ($number = 1; $number <= 8; $number++) {
                if ($omitKjvSecond && $translation['id'] === 'eng_kjv' && $number === 2) {
                    continue;
                }
                $content[] = ['type' => 'verse', 'number' => $number, 'text' => 'Fixture verse '.$number.'. Read-only source words.'.($number === 8 ? ' Second paragraph.' : ''), 'footnotes' => [['text' => 'Omit footnote']]];
            }

            return Http::response(['translation' => $translation, 'book' => ['id' => 'JHN'], 'chapter' => ['number' => 3, 'content' => $content]]);
        });
    }

    public function test_bible_endpoints_require_authentication(): void
    {
        $this->getJson('/studio/bible/translations')->assertUnauthorized();
        $this->getJson('/studio/bible/books?translation=BSB')->assertUnauthorized();
        $this->getJson('/studio/bible/chapter')->assertUnauthorized();
        $this->postJson('/studio/bible/preview', $this->selection())->assertUnauthorized();
        $this->postJson('/studio/bible/live', $this->selection())->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_catalogue_only_exposes_approved_public_domain_versions_without_credentials(): void
    {
        $this->owner();
        $this->fakeSource();
        $this->getJson('/studio/bible/translations')->assertOk()->assertJsonCount(5)->assertJsonPath('0.code', 'KJV')->assertJsonPath('1.code', 'BSB');
        $this->getJson('/studio/bible/translations')->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => ! $request->hasHeader('api-key'));
        $this->getJson('/studio/bible/books?translation=NIV')->assertUnprocessable();
        $this->getJson('/studio/bible/books?translation=OTHER')->assertUnprocessable();
    }

    public function test_companion_can_browse_then_send_a_verse_to_its_output(): void
    {
        $this->owner();
        $this->fakeSource();
        $state = $this->getJson('/studio/companion/state')->assertOk()->assertJsonPath('can_use_bible', true);
        $take = [
            'action' => 'bible', 'translation' => 'BSB', 'book' => 'JHN', 'chapter' => 'JHN.3',
            'verse' => 2, 'expected_revision' => $state->json('live.revision'),
            'expected_operator' => $state->json('projector_user.id'),
        ];
        $this->getJson('/studio/bible/chapter?translation=BSB&book=JHN&chapter=JHN.3')->assertOk();
        $this->postJson('/studio/companion/control', $take)->assertOk()
            ->assertJsonPath('live.snapshot.reference', 'John 3:2 · BSB')
            ->assertJsonPath('live.snapshot.body', '2 Fixture verse 2. Read-only source words.');
        $this->postJson('/studio/companion/control', $take)->assertConflict();
        config(['billing.bible_enabled' => false]);
        $this->getJson('/studio/companion/state')->assertOk()->assertJsonPath('can_use_bible', false);
        $this->postJson('/studio/companion/control', $take)->assertForbidden();
    }

    public function test_remote_sends_the_prepared_editions_in_order_only_when_both_have_the_verse(): void
    {
        $this->owner();
        $this->fakeSource(omitKjvSecond: true);
        $operator = auth()->user();
        $state = StudioState::forUser($operator);
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Current speaker']]);
        $pair = ['translation' => 'BSB', 'second_translation' => 'KJV'];
        $this->putJson('/studio/bible/editions', $pair)->assertOk()->assertJsonPath('editions', ['BSB', 'KJV']);
        $code = $this->postJson('/studio/companion/code')->assertOk()->json('code');
        $member = User::factory()->create(['account_owner_id' => $operator->id]);
        $this->actingAs($member)->postJson('/studio/companion/pair', ['code' => $code])->assertOk();
        $this->getJson('/studio/companion/state?include_library=0')->assertOk()
            ->assertJsonPath('prepared_bible_editions', ['BSB', 'KJV'])->assertJsonPath('live.snapshot.body', 'Current speaker');
        $take = [...$pair, 'action' => 'bible', 'expected_operator' => $operator->id, 'expected_revision' => $state->revision,
            'book' => 'JHN', 'chapter' => 'JHN.3', 'verse' => 2];
        $this->postJson('/studio/companion/control', $take)->assertUnprocessable()->assertSee('Right column (KJV)');
        $this->postJson('/studio/companion/control', [...$take, 'second_translation' => null])->assertConflict();
        $this->assertSame('Current speaker', $state->fresh()->snapshot['body']);
        $this->assertSame($state->revision, $state->fresh()->revision);
        $this->postJson('/studio/companion/control', [...$take, 'verse' => 1])->assertOk()
            ->assertJsonPath('live.snapshot.columns.0.reference', 'John 3:1 · BSB')
            ->assertJsonPath('live.snapshot.columns.1.reference', 'John 3:1 · KJV');
        $this->assertNull(StudioState::forUser($member)->snapshot);
        $reversed = ['translation' => 'KJV', 'second_translation' => 'BSB'];
        $this->actingAs($operator)->putJson('/studio/bible/editions', $reversed)->assertOk();
        $take = [...$take, 'verse' => 1, 'expected_revision' => $state->fresh()->revision];
        $this->actingAs($member)->postJson('/studio/companion/control', $take)->assertConflict();
        $this->postJson('/studio/companion/control', [...$take, ...$reversed])->assertOk()
            ->assertJsonPath('live.snapshot.columns.0.reference', 'John 3:1 · KJV')
            ->assertJsonPath('live.snapshot.columns.1.reference', 'John 3:1 · BSB');
    }

    public function test_chapters_are_served_from_cache_for_six_months_then_refetched(): void
    {
        $this->owner();
        $this->fakeSource();
        $url = '/studio/bible/chapter?translation=BSB&book=JHN&chapter=JHN.3';

        $this->getJson($url)->assertOk()->assertJsonCount(8, 'verses');
        Http::assertSentCount(2);

        $this->travel(5)->months();
        $this->getJson($url)->assertOk()->assertJsonPath('provider', 'ao-lab');
        $this->postJson('/studio/bible/preview', $this->selection())->assertOk();
        Http::assertSentCount(2);

        $this->travel(2)->months();
        $this->travel(1)->seconds();
        $this->getJson($url)->assertOk()->assertJsonCount(8, 'verses');
        Http::assertSentCount(4);
    }

    public function test_chapter_text_is_read_only_and_preview_does_not_modify_live_or_create_items(): void
    {
        $state = $this->owner();
        $before = $state->snapshot;
        $this->fakeSource();
        $this->getJson('/studio/bible/books?translation=BSB')->assertOk()->assertJsonCount(3, '0.chapters')->assertJsonPath('0.chapters.2.number', 3);
        $this->getJson('/studio/bible/chapter?translation=BSB&book=JHN&chapter=JHN.3')->assertOk()->assertJsonCount(8, 'verses')->assertJsonPath('verses.0.text', 'Fixture verse 1. Read-only source words.')->assertJsonPath('verses.7.text', 'Fixture verse 8. Read-only source words. Second paragraph.')->assertDontSee('Omit footnote');
        $this->postJson('/studio/bible/preview', $this->selection())->assertOk()->assertJsonCount(1, 'slides')->assertJsonPath('slides.0.body', "1 Fixture verse 1. Read-only source words.\n2 Fixture verse 2. Read-only source words.")->assertJsonPath('slides.0.reference', 'John 3:1–2 · BSB')->assertJsonPath('slides.0.copyright', 'Berean Standard Bible · Public domain · Source: AO Lab Free Use Bible API')->assertJsonMissingPath('slides.0.fums_token');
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
        $this->postJson('/studio/bible/live', $body)->assertOk()->assertJsonPath('snapshot.kind', 'bible')->assertJsonPath('snapshot.reference', 'John 3:1–2 · BSB');
        $published = $state->fresh()->snapshot;
        foreach ([['body' => 'Injected scripture'], ['verses' => [199]], ['verses' => [1, 1]], ['verses' => []], ['slide_index' => 100], ['book' => 'XXX'], ['chapter' => 'JHN.999'], ['config' => [...$body['config'], 'body' => 'Injected scripture']]] as $invalid) {
            $this->postJson('/studio/bible/live', [...$body, ...$invalid])->assertUnprocessable();
            $this->assertSame($published, $state->fresh()->snapshot);
        }
        $this->postJson('/studio/items', ['kind' => 'bible'])->assertUnprocessable();
        $this->assertDatabaseCount('graphic_items', 0);
        Event::assertDispatchedTimes(LiveStateChanged::class, 1);
    }

    public function test_worship_colour_is_workspace_scoped_and_applies_to_new_cues_only(): void
    {
        $state = $this->owner();
        $this->fakeSource();
        $selection = $this->selection();
        $this->postJson('/studio/bible/live', $selection)->assertOk();
        $old = $state->fresh();
        $this->putJson('/studio/worship-background', ['source' => 'song', 'background' => '#123456'])->assertOk();
        $this->assertSame($old->snapshot, $state->fresh()->snapshot);
        $this->assertSame($old->revision, $state->fresh()->revision);
        $this->postJson('/studio/bible/preview', $selection)->assertOk()->assertJsonPath('slides.0.background', '#123456');
        $this->postJson('/studio/bible/live', $selection)->assertOk()->assertJsonPath('snapshot.background', '#123456')->assertJsonPath('snapshot.foreground', $selection['config']['foreground']);
        $this->getJson('/output/'.$state->output_token.'/state')->assertOk()->assertJsonPath('snapshot.background', '#123456');
        $this->actingAs(User::factory()->create());
        $this->postJson('/studio/bible/preview', $selection)->assertOk()->assertJsonPath('slides.0.background', $selection['config']['background']);
    }

    public function test_free_scripture_reaches_output_and_projector_and_can_be_cleared(): void
    {
        config(['billing.enforce' => true]);
        $state = $this->owner();
        $this->fakeSource();
        $this->getJson('/studio/library')->assertOk()->assertJsonPath('items', [])->assertJsonPath('songBookmarks', [])->assertJsonPath('logos', []);
        $this->postJson('/studio/bible/preview', $this->selection())->assertOk();
        $this->assertNull($state->fresh()->snapshot);
        $this->postJson('/studio/bible/live', $this->selection())->assertOk()->assertJsonPath('snapshot.kind', 'bible');
        foreach (['output', 'projector'] as $display) {
            $this->get('/'.$display.'/'.$state->output_token)->assertInertia(fn ($page) => $page->where('initial.snapshot.kind', 'bible')->etc());
        }
        $this->deleteJson('/studio/live')->assertOk()->assertJsonPath('snapshot', null);
        $this->getJson('/output/'.$state->output_token.'/state')->assertOk()->assertJsonPath('snapshot', null);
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
        $this->postJson('/studio/bible/preview', [...$body, 'verses' => [4, 1, 2]])->assertOk()->assertJsonPath('slides.0.reference', 'John 3:1–2, 4 · BSB');
    }

    public function test_pair_is_published_as_one_verified_snapshot_and_failed_side_keeps_it_intact(): void
    {
        $state = $this->owner();
        $this->fakeSource();
        $pair = [...$this->selection(), 'second_translation' => 'KJV', 'slide_index' => 1];
        $preview = $this->postJson('/studio/bible/preview', $pair)->assertOk()->assertJsonCount(2, 'slides')->json('slides.1');
        $this->assertNull($state->fresh()->snapshot);
        $this->postJson('/studio/bible/live', $pair)->assertOk()->assertJsonPath('snapshot.columns.0.reference', 'John 3:2 · BSB')->assertJsonPath('snapshot.columns.1.reference', 'John 3:2 · KJV');
        foreach (['projector', 'output'] as $target) {
            $this->get('/'.$target.'/'.$state->output_token)->assertInertia(fn ($page) => $page->where('initial.snapshot.columns.1.copyright', $preview['columns'][1]['copyright'])->etc());
        }
        $before = $state->fresh()->snapshot;
        $this->postJson('/studio/bible/live', [...$pair, 'second_translation' => 'YV-111'])->assertUnprocessable();
        $this->postJson('/studio/bible/live', [...$pair, 'second_translation' => 'BSB'])->assertUnprocessable();
        $this->assertSame($before, $state->fresh()->snapshot);
        Event::assertDispatchedTimes(LiveStateChanged::class, 1);
    }

    public function test_supported_catalogue_is_the_same_in_local_and_production_with_an_app_key(): void
    {
        foreach (['local', 'production'] as $environment) {
            app()->instance('env', $environment);
            config(['services.bible.youversion_key' => 'test-fixture']);
            $this->assertSame(config('bible_editions'), YouVersionBible::editions());
            config(['services.bible.youversion_key' => null]);
            $this->assertSame([], YouVersionBible::editions());
        }
    }

    public function test_every_listed_youversion_edition_can_be_sent_live_in_local_studio(): void
    {
        $this->owner();
        app()->instance('env', 'local');
        $this->withSession(['_token' => 'fixture-session-token'])->withHeader('X-CSRF-TOKEN', 'fixture-session-token');
        config(['services.bible.youversion_key' => 'test-fixture']);
        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (preg_match('~/bibles/(\d+)$~', $path, $match)) {
                return Http::response(['id' => (int) $match[1], 'books' => ['JHN'], 'localized_abbreviation' => 'Fixture', 'copyright' => 'Fixture attribution', 'publisher_name' => ((int) $match[1] === 111 ? 'Biblica' : 'Fixture publisher')]);
            }

            return Http::response(['id' => 'JHN.3', 'content' => '<span class="yv-v" v="1"></span>Fixture verse']);
        });
        $selection = [...$this->selection(), 'verses' => [1]];
        foreach (array_keys(config('bible_editions')) as $code) {
            $this->postJson('/studio/bible/live', [...$selection, 'translation' => $code])
                ->assertOk()->assertJsonPath('snapshot.body', '1 Fixture verse');
        }
        $this->postJson('/studio/bible/live', [...$selection, 'translation' => 'YV-111', 'second_translation' => 'YV-1614'])
            ->assertOk()->assertJsonCount(2, 'snapshot.columns')->assertJsonPath('snapshot.columns.0.biblica_attribution', true)->assertJsonPath('snapshot.columns.1.biblica_attribution', false);
    }

    public function test_missing_right_verse_rejects_the_pair_without_replacing_the_previous_cue(): void
    {
        $state = $this->owner();
        $this->fakeSource(omitKjvSecond: true);
        $this->postJson('/studio/bible/live', $this->selection())->assertOk();
        $before = $state->fresh()->livePayload();
        $this->postJson('/studio/bible/live', [...$this->selection(), 'second_translation' => 'KJV'])->assertUnprocessable()->assertSee('Right column (KJV)');
        $this->assertSame($before['revision'], $state->fresh()->revision);
        $this->assertSame($before['snapshot'], $state->fresh()->snapshot);
        Event::assertDispatchedTimes(LiveStateChanged::class, 1);
    }

    public function test_provider_notes_are_separate_and_headings_never_enter_scripture_text(): void
    {
        $verses = YouVersionBible::parseVerses('<div class="s1">Heading</div><span class="yv-v" v="1"></span><span class="yv-vlbl">1</span>Èdè <span>fixture</span><span class="yv-n f">First note</span><div class="s1">New heading</div><div><span class="yv-v" v="2"></span>Two</div>');
        $this->assertSame([['number' => 1, 'text' => 'Èdè fixture', 'notes' => ['First note']], ['number' => 2, 'text' => 'Two', 'notes' => []]], $verses);
    }

    public function test_unapproved_license_prevents_display_and_keeps_live_unchanged(): void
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
        config(['services.bible.base_url' => 'https://example.com']);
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
