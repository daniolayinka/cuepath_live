<?php

namespace Tests\Feature;

use App\Models\GraphicItem;
use App\Models\StudioState;
use App\Models\User;
use App\SongLyrics;
use Illuminate\Support\Str;
use Tests\TestCase;

class SongImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        StudioState::forUser($owner);

        return $owner;
    }

    private function song(string $id = 'source-one'): array
    {
        return ['id' => $id, 'title' => 'A saved worship song', 'artist' => 'Artist credit', 'lyrics' => "[Verse 1]\nFirst line\nSecond line\n\n[Chorus]\nChorus line\n[force-verse-break]\nFinal line", 'churchId' => 'source-workspace-a'];
    }

    private function payload(array $songs): array
    {
        return ['source' => 'cloudofworship', 'version' => 1, 'songs' => $songs];
    }

    private function commit(array $songs, array $selected = [0], bool $copies = false, ?string $batch = null): array
    {
        return [...$this->payload($songs), 'selected' => $selected, 'allow_copies' => $copies, 'confirmed' => true, 'batch_id' => $batch ?? (string) Str::uuid()];
    }

    public function test_import_requires_sign_in_and_explicit_confirmation(): void
    {
        $this->get('/studio/songs/import')->assertRedirect('/login');
        $this->postJson('/studio/songs/import/preview', $this->payload([$this->song()]))->assertUnauthorized();
        $this->owner();
        $body = $this->commit([$this->song()]);
        $body['confirmed'] = false;
        $this->postJson('/studio/songs/import', $body)->assertUnprocessable();
        $this->postJson('/studio/songs/import/preview', $this->payload([$this->song()]))->assertOk()->assertJsonPath('rows.0.status', 'new')->assertJsonPath('rows.0.sections.1.label', 'Chorus');
        $this->assertDatabaseCount('graphic_items', 0);
        $this->assertDatabaseCount('song_import_receipts', 0);
    }

    public function test_import_preserves_raw_lyrics_and_credits_without_changing_live_output(): void
    {
        $owner = $this->owner();
        $state = StudioState::forUser();
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Stay live'], 'revision' => 9]);
        $song = $this->song();
        $this->postJson('/studio/songs/import', $this->commit([$song]))->assertOk()->assertJsonPath('imported', 1);
        $item = GraphicItem::firstOrFail();
        $this->assertSame($owner->id, $item->user_id);
        $this->assertSame($song['lyrics'], $item->lyrics);
        $this->assertSame($song['artist'], $item->artist);
        $this->assertSame(['Verse 1', 'Chorus', 'Slide 3'], array_column($item->sections, 'label'));
        $this->assertSame('First line'."\n".'Second line', $item->sections[0]['text']);
        $this->assertSame('cloudofworship', $item->import_source['provider']);
        $this->assertSame('Stay live', $state->fresh()->snapshot['body']);
        $this->assertSame(9, $state->fresh()->revision);
    }

    public function test_existing_songs_and_repeated_transfer_records_are_skipped_by_default(): void
    {
        $this->owner();
        $song = $this->song();
        $this->postJson('/studio/songs/import', $this->commit([$song]))->assertOk();
        $this->postJson('/studio/songs/import/preview', $this->payload([$song]))->assertJsonPath('rows.0.status', 'duplicate');
        $this->postJson('/studio/songs/import', $this->commit([$song]))->assertJsonPath('imported', 0)->assertJsonPath('skipped', 1);
        $different = [...$song, 'id' => 'new-id', 'artist' => 'Another artist credit', 'lyrics' => 'Different version'];
        $this->postJson('/studio/songs/import/preview', $this->payload([$different]))->assertJsonPath('rows.0.status', 'conflict');
        $this->postJson('/studio/songs/import', $this->commit([$different]))->assertJsonPath('imported', 0);
        $this->postJson('/studio/songs/import', $this->commit([$different], [0], true))->assertJsonPath('imported', 1);
        $fresh = [...$song, 'id' => 'fresh', 'title' => 'Fresh song'];
        $this->postJson('/studio/songs/import', $this->commit([$fresh, $fresh], [0, 1]))->assertJsonPath('imported', 1)->assertJsonPath('skipped', 1);
        $this->assertDatabaseCount('graphic_items', 3);
    }

    public function test_network_retry_is_idempotent_even_when_importing_separate_copies(): void
    {
        $this->owner();
        $body = $this->commit([$this->song()], [0], true);
        $first = $this->postJson('/studio/songs/import', $body)->assertOk()->json();
        $this->postJson('/studio/songs/import', $body)->assertOk()->assertExactJson($first);
        $this->assertDatabaseCount('graphic_items', 1);
        $body['songs'][0]['title'] = 'Changed batch';
        $this->postJson('/studio/songs/import', $body)->assertConflict();
    }

    public function test_members_import_into_the_shared_workspace_and_other_accounts_stay_separate(): void
    {
        $owner = $this->owner();
        $member = User::factory()->create();
        $member->account_owner_id = $owner->id;
        $member->save();
        $this->actingAs($member);
        $this->postJson('/studio/songs/import', $this->commit([$this->song()]))->assertJsonPath('imported', 1);
        $this->assertDatabaseHas('graphic_items', ['user_id' => $owner->id]);
        $this->actingAs($owner);
        $this->postJson('/studio/songs/import/preview', $this->payload([$this->song()]))->assertJsonPath('rows.0.status', 'duplicate');
        $this->actingAs(User::factory()->create());
        $this->postJson('/studio/songs/import/preview', $this->payload([$this->song()]))->assertJsonPath('rows.0.status', 'new');
    }

    public function test_bad_records_are_reported_and_cannot_be_silently_truncated_or_imported(): void
    {
        $this->owner();
        $invalid = [...$this->song(), 'lyrics' => '', 'title' => str_repeat('x', 161)];
        $this->postJson('/studio/songs/import/preview', $this->payload([$invalid, $this->song()]))->assertJsonPath('rows.0.status', 'invalid')->assertJsonPath('rows.1.status', 'new');
        $this->postJson('/studio/songs/import', $this->commit([$invalid, $this->song()], [0, 1]))->assertJsonPath('imported', 1)->assertJsonPath('skipped', 1);
        $this->postJson('/studio/songs/import', $this->commit([$this->song()], [1]))->assertUnprocessable();
        $this->postJson('/studio/songs/import/preview', [...$this->payload([$this->song()]), 'source' => 'https://private-server.test'])->assertUnprocessable();
        $this->postJson('/studio/songs/import/preview', $this->payload(['wrong-key' => $this->song()]))->assertUnprocessable();
    }

    public function test_long_sections_are_split_at_word_boundaries_without_losing_words(): void
    {
        $lyrics = '[Chorus]'."\n".trim(str_repeat('A saved lyric line ', 200));
        $sections = SongLyrics::sections($lyrics);
        $this->assertGreaterThan(1, count($sections));
        foreach ($sections as $section) {
            $this->assertLessThanOrEqual(1200, mb_strlen($section['text']));
        }
        $this->assertSame(trim(str_repeat('A saved lyric line ', 200)), implode(' ', array_column($sections, 'text')));
        $this->assertSame('Chorus (2)', $sections[1]['label']);
    }
}
