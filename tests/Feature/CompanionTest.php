<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CompanionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.enforce' => true]);
        Event::fake([LiveStateChanged::class]);
    }

    private function paid(): User
    {
        return User::factory()->create(['paid_until' => now()->addMonth()]);
    }

    public function test_free_and_anonymous_users_cannot_control_paid_companion(): void
    {
        $this->get('/companion')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/companion')->assertForbidden();
        $this->postJson('/studio/companion/control', ['action' => 'clear', 'expected_revision' => 0])->assertForbidden();
    }

    public function test_song_selection_and_advancing_are_authoritative_and_reject_stale_commands(): void
    {
        $user = $this->paid();
        $song = GraphicItem::factory()->create(['user_id' => $user->id, 'kind' => 'song', 'title' => 'Test song', 'sections' => [['label' => 'Verse', 'text' => 'First verse'], ['label' => 'Chorus', 'text' => 'Second verse']]]);
        $this->actingAs($user);
        $state = $this->getJson('/studio/companion/state')->assertOk()->json();
        $response = $this->postJson('/studio/companion/control', ['action' => 'item', 'item_id' => $song->id, 'expected_revision' => $state['live']['revision']])->assertOk();
        $response->assertJsonPath('live.snapshot.body', 'Test song')->assertJsonPath('cursor.count', 3);
        $revision = $response->json('live.revision');
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $revision])->assertOk()->assertJsonPath('live.snapshot.body', 'First verse');
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $revision])->assertConflict();
        $current = StudioState::forUser($user);
        $current->update(['revision' => $current->revision + 1]);
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $current->revision])->assertConflict();
    }

    public function test_pairing_is_one_use_workspace_scoped_revocable_and_controls_the_target_only(): void
    {
        $owner = $this->paid();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $other = $this->paid();
        $this->actingAs($owner);
        $ownerState = StudioState::forUser($owner);
        $code = $this->postJson('/studio/companion/code')->assertOk()->json('code');
        $this->actingAs($other)->postJson('/studio/companion/pair', ['code' => $code])->assertUnprocessable();
        $this->actingAs($member)->postJson('/studio/companion/pair', ['code' => strtolower($code)])->assertOk();
        $this->postJson('/studio/companion/pair', ['code' => $code])->assertUnprocessable();
        $this->postJson('/studio/companion/control', ['action' => 'announcement', 'text' => 'Please take your seats.', 'expected_revision' => $ownerState->revision])->assertOk();
        $this->assertSame('Please take your seats.', $ownerState->fresh()->snapshot['body']);
        $this->assertNull(StudioState::forUser($member)->snapshot);
        $pairing = DB::table('companion_pairings')->first();
        $this->actingAs($other)->deleteJson('/studio/companion/pair/'.$pairing->id)->assertNotFound();
        $this->actingAs($owner)->deleteJson('/studio/companion/pair/'.$pairing->id)->assertOk();
        $this->actingAs($member)->getJson('/studio/companion/state')->assertConflict();
        $this->deleteJson('/studio/companion/pair')->assertOk();
        $this->getJson('/studio/companion/state')->assertOk()->assertJsonPath('paired', false);
    }

    public function test_expired_codes_and_removed_team_access_cannot_control_an_output(): void
    {
        $owner = $this->paid();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $code = $this->actingAs($owner)->postJson('/studio/companion/code')->json('code');
        $this->travel(6)->minutes();
        $this->actingAs($member)->postJson('/studio/companion/pair', ['code' => $code])->assertUnprocessable();
        $owner->forceFill(['paid_until' => now()->subMinute()])->save();
        $this->getJson('/studio/companion/state')->assertForbidden();
    }

    public function test_foreign_content_and_arbitrary_target_ids_are_rejected_and_documents_advance(): void
    {
        $user = $this->paid();
        $other = $this->paid();
        $asset = MediaAsset::create(['user_id' => $user->id, 'title' => 'Document', 'kind' => 'docx', 'source' => 'r2', 'status' => 'ready', 'metadata' => ['pages' => 2, 'page_texts' => ['One', 'Two'], 'font_size' => 52]]);
        $foreign = GraphicItem::factory()->create(['user_id' => $other->id]);
        $this->actingAs($user);
        $state = StudioState::forUser($user);
        $this->postJson('/studio/companion/control', ['action' => 'clear', 'target_user_id' => $other->id, 'expected_revision' => $state->revision])->assertUnprocessable();
        $this->postJson('/studio/companion/control', ['action' => 'item', 'item_id' => $foreign->id, 'expected_revision' => $state->revision])->assertNotFound();
        $first = $this->postJson('/studio/companion/control', ['action' => 'media', 'asset_id' => $asset->id, 'expected_revision' => $state->revision])->assertOk()->assertJsonPath('live.background.page', 1);
        $second = $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $first->json('live.revision')])->assertOk()->assertJsonPath('live.background.page', 2);
        $this->postJson('/studio/companion/control', ['action' => 'next', 'expected_revision' => $second->json('live.revision')])->assertUnprocessable();
    }
}
