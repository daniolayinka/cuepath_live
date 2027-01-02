<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\StudioState;
use App\Models\TranscriptGroup;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class TranscriptWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }

    private function entry(): array
    {
        return ['id' => (string) Str::uuid(), 'session_id' => (string) Str::uuid(), 'sequence' => 0, 'body' => 'The Lord is my shepherd.', 'language' => 'en-US', 'captured_at' => now()->toISOString()];
    }

    public function test_a_ninety_minute_transcript_can_store_more_than_sixty_six_paragraphs(): void
    {
        $this->actingAs(User::factory()->create());
        $id = $this->postJson('/studio/transcribe/groups', ['name' => 'Long meeting'])->assertCreated()->json('id');
        $session = (string) Str::uuid();
        $entries = [];
        for ($i = 0; $i < 150; $i++) {
            $entries[] = [...$this->entry(), 'session_id' => $session, 'sequence' => $i, 'body' => trim(str_repeat('meeting ', 100)), 'captured_at' => now()->subMinutes(90)->addSeconds($i * 36)->toISOString()];
        }
        foreach (array_chunk($entries, 50) as $batch) {
            $this->postJson("/studio/transcribe/groups/$id/entries", ['entries' => $batch])->assertOk()->assertJsonCount(50, 'saved');
        }
        $this->getJson('/studio/transcribe/groups')->assertOk()->assertJsonCount(150, '0.entries');
        $this->assertDatabaseCount('transcript_entries', 150);
    }

    public function test_owner_setup_is_single_use_and_authentication_is_required(): void
    {
        $this->getJson('/studio/transcribe/groups')->assertUnauthorized();
        $this->post('/setup', ['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'Strong-password-123', 'password_confirmation' => 'Strong-password-123'])->assertRedirect('/companion');
        $this->assertAuthenticated();
        $this->post('/setup', ['name' => 'Another'])->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_replayed_final_result_does_not_duplicate_or_overwrite_reviewed_words(): void
    {
        $this->actingAs(User::factory()->create());
        $id = $this->postJson('/studio/transcribe/groups', ['name' => 'Sunday service'])->assertCreated()->json('id');
        $entry = $this->entry();
        $this->postJson("/studio/transcribe/groups/$id/entries", ['entries' => [$entry]])->assertOk()->assertJson(['saved' => [$entry['id']]]);
        $this->patchJson('/studio/transcribe/entries/'.$entry['id'], ['body' => 'Reviewed words.'])->assertOk();
        $this->postJson("/studio/transcribe/groups/$id/entries", ['entries' => [$entry]])->assertOk();
        $this->assertDatabaseCount('transcript_entries', 1);
        $this->assertDatabaseHas('transcript_entries', ['id' => $entry['id'], 'body' => 'Reviewed words.']);
        $this->getJson('/studio/transcribe/groups')->assertJsonPath('0.entries.0.body', 'Reviewed words.');
    }

    public function test_groups_and_entries_are_isolated_between_owners(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = TranscriptGroup::create(['name' => 'Private', 'user_id' => $owner->id]);
        $entry = $group->entries()->create($this->entry());
        $this->actingAs($other);
        $this->getJson('/studio/transcribe/groups')->assertExactJson([]);
        $this->patchJson("/studio/transcribe/groups/$group->id", ['name' => 'Changed'])->assertNotFound();
        $this->deleteJson("/studio/transcribe/groups/$group->id")->assertNotFound();
        $this->postJson("/studio/transcribe/groups/$group->id/entries", ['entries' => [$this->entry()]])->assertNotFound();
        $this->patchJson("/studio/transcribe/entries/$entry->id", ['body' => 'Changed'])->assertNotFound();
        $this->deleteJson("/studio/transcribe/entries/$entry->id")->assertNotFound();
    }

    public function test_conflicting_entry_id_cannot_be_reassigned_to_another_group(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $one = TranscriptGroup::create(['name' => 'One', 'user_id' => $user->id]);
        $two = TranscriptGroup::create(['name' => 'Two', 'user_id' => $user->id]);
        $entry = $this->entry();
        $one->entries()->create($entry);
        $this->postJson("/studio/transcribe/groups/$two->id/entries", ['entries' => [$this->entry(), $entry]])->assertConflict();
        $this->assertDatabaseCount('transcript_entries', 1);
    }

    public function test_invalid_batches_are_rejected_and_group_delete_removes_entries(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $group = TranscriptGroup::create(['name' => 'One', 'user_id' => $user->id]);
        $this->postJson("/studio/transcribe/groups/$group->id/entries", ['entries' => [['id' => 'invalid']]])->assertUnprocessable();
        $this->postJson('/studio/transcribe/groups', ['name' => str_repeat('a', 161)])->assertUnprocessable();
        $entry = $this->entry();
        $group->entries()->create($entry);
        $this->deleteJson("/studio/transcribe/groups/$group->id")->assertNoContent();
        $this->assertDatabaseCount('transcript_groups', 0);
        $this->assertDatabaseCount('transcript_entries', 0);
    }

    public function test_transcript_designs_persist_and_only_explicit_publish_changes_live(): void
    {
        Event::fake([LiveStateChanged::class]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $state = StudioState::factory()->create();
        $group = TranscriptGroup::create(['name' => 'Sunday', 'user_id' => $user->id]);
        $entry = $group->entries()->create($this->entry());
        $design = ['layout' => 'full', 'background' => '#172239', 'foreground' => '#FFFFFF', 'accent' => '#B89A5A', 'font_size' => 86, 'logo_id' => null, 'bold' => false, 'italic' => true, 'text_align' => 'left'];
        foreach (['full', 'left', 'right', 'quarter'] as $layout) {
            $design['layout'] = $layout;
            $this->patchJson("/studio/transcribe/groups/$group->id", ['config' => $design])->assertOk()->assertJsonPath('config.layout', $layout);
            $this->assertNull($state->fresh()->snapshot);
            $this->postJson("/studio/transcribe/entries/$entry->id/live", ['config' => $design])->assertOk()->assertJsonPath('snapshot.kind', 'transcribe')->assertJsonPath('snapshot.body', $entry->body)->assertJsonPath('snapshot.layout', $layout);
            $state->refresh();
            $state->update(['snapshot' => null]);
        }
        $this->assertSame(4, $state->fresh()->revision);
        Event::assertDispatched(LiveStateChanged::class, 4);
        $this->getJson('/studio/transcribe/groups')->assertJsonPath('0.config.layout', 'quarter');
        $before = $state->fresh()->livePayload();
        $this->patchJson("/studio/transcribe/entries/$entry->id", ['body' => 'Reviewed text.'])->assertOk();
        $this->assertSame($before, $state->fresh()->livePayload());
        $this->postJson("/studio/transcribe/entries/$entry->id/live", ['config' => $design, 'body' => 'Untrusted override'])->assertOk()->assertJsonPath('snapshot.body', 'Reviewed text.');
        $design['layout'] = 'invalid';
        $this->postJson("/studio/transcribe/entries/$entry->id/live", ['config' => $design])->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->postJson("/studio/transcribe/entries/$entry->id/live", ['config' => $design])->assertNotFound();
    }

    public function test_merging_paragraphs_preserves_text_without_changing_live(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $state = StudioState::factory()->create();
        $group = TranscriptGroup::create(['name' => 'Service', 'user_id' => $user->id]);
        $first = $group->entries()->create($this->entry());
        $second = $group->entries()->create([...$this->entry(), 'body' => 'Continued thought.']);
        $before = $state->fresh()->livePayload();
        $this->postJson("/studio/transcribe/entries/$second->id/merge", ['previous_id' => $first->id])->assertOk()->assertJsonPath('body', $first->body.' Continued thought.');
        $this->assertDatabaseCount('transcript_entries', 1);
        $this->assertSame($before, $state->fresh()->livePayload());
        $other = TranscriptGroup::create(['name' => 'Other', 'user_id' => $user->id]);
        $foreign = $other->entries()->create($this->entry());
        $this->postJson("/studio/transcribe/entries/$foreign->id/merge", ['previous_id' => $first->id])->assertNotFound();
    }
}
