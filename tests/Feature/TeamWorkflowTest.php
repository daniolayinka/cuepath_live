<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\LogoAsset;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeamWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Event::fake([LiveStateChanged::class]);
    }

    public function test_member_outputs_are_generated_beyond_the_legacy_single_account_id_limit(): void
    {
        $owner = User::factory()->create();
        $existing = StudioState::factory()->create(['id' => 256, 'user_id' => $owner->id, 'snapshot' => ['kind' => 'excerpt', 'body' => 'Keep this live']]);
        $token = $existing->output_token;
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $this->actingAs($member);
        $output = StudioState::forUser($member);
        $this->assertGreaterThan(256, $output->id);
        $this->assertSame($member->id, $output->user_id);
        $this->assertNotSame($token, $output->output_token);
        $this->assertSame($token, $existing->fresh()->output_token);
        $this->assertSame('Keep this live', $existing->fresh()->snapshot['body']);
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        StudioState::forUser($user);

        return $user;
    }

    private function member(User $owner): User
    {
        $member = User::factory()->create();
        $member->account_owner_id = $owner->id;
        $member->save();
        StudioState::forUser($member);

        return $member;
    }

    private function graphic(string $body): array
    {
        $data = GraphicItem::factory()->make()->only('kind', 'title', 'config', 'sections');
        $data['kind'] = 'excerpt';
        $data['config']['body'] = $body;
        $data['config']['layout'] = 'full';
        $data['config']['template'] = 'plain';
        $data['config']['logo_id'] = null;

        return $data;
    }

    public function test_invitation_creates_a_member_with_shared_content_and_a_separate_output(): void
    {
        config(['billing.trial_signups' => true]);
        $owner = $this->owner();
        $original = StudioState::forUser()->output_token;
        $id = $this->postJson('/studio/items', $this->graphic('Existing words'))->assertCreated()->json('id');
        $invite = $this->postJson('/studio/team/invitations', ['email' => 'member@example.test'])->assertCreated()->json();
        $token = basename($invite['url']);
        $this->assertDatabaseMissing('team_invitations', ['token_hash' => $token]);
        $this->get($invite['url'])->assertOk();
        $this->post('/join/'.$token, ['name' => 'Member', 'password' => 'Strong-member-password!', 'password_confirmation' => 'Strong-member-password!', 'account_owner_id' => 999])->assertRedirect('/');
        $member = User::where('email', 'member@example.test')->firstOrFail();
        $this->assertSame($owner->id, $member->account_owner_id);
        $this->assertAuthenticatedAs($member);
        $this->assertFalse($member->trial_eligible);
        $this->assertNull($member->trial_started_at);
        $this->assertNotSame($original, StudioState::forUser($member)->output_token);
        $this->assertSame($original, StudioState::forUser($owner)->output_token);
        $this->getJson('/studio/library')->assertJsonPath('items.0.id', $id);
        $new = $this->postJson('/studio/items', $this->graphic('Member words'))->assertCreated()->json('id');
        $this->assertDatabaseHas('graphic_items', ['id' => $new, 'user_id' => $owner->id]);
        $this->postJson('/studio/team/invitations', ['email' => 'blocked@example.test'])->assertForbidden();
        $this->post('/join/'.$token, ['name' => 'Reuse', 'password' => 'Strong-member-password!', 'password_confirmation' => 'Strong-member-password!'])->assertNotFound();
    }

    public function test_every_member_publishes_and_clears_only_their_own_output(): void
    {
        $owner = $this->owner();
        $member = $this->member($owner);
        $ownerState = StudioState::forUser($owner);
        $memberState = StudioState::forUser($member);
        $this->postJson('/studio/live', $this->graphic('Owner screen'))->assertOk();
        $this->actingAs($member);
        $this->postJson('/studio/live', $this->graphic('Member screen'))->assertOk();
        $this->getJson('/output/'.$ownerState->output_token.'/state')->assertJsonPath('snapshot.body', 'Owner screen');
        $this->getJson('/output/'.$memberState->output_token.'/state')->assertJsonPath('snapshot.body', 'Member screen');
        $this->deleteJson('/studio/live')->assertOk();
        $this->assertSame('Owner screen', $ownerState->fresh()->snapshot['body']);
        $this->assertNull($memberState->fresh()->snapshot);
        $this->postJson('/studio/output/regenerate')->assertOk();
        $this->getJson('/output/'.$memberState->output_token.'/state')->assertNotFound();
        $this->getJson('/output/'.$ownerState->output_token.'/state')->assertOk();
        $id = $this->postJson('/studio/media/assets', ['group_id' => $this->mediaGroupId('video'), 'title' => 'Shared video', 'kind' => 'video', 'url' => 'https://example.test/video.mp4'])->assertCreated()->json('id');
        $this->postJson('/studio/media/live', ['asset_id' => $id])->assertOk();
        $this->assertNull($ownerState->fresh()->background);
        $this->actingAs($owner);
        $this->getJson('/studio/media')->assertJsonPath('assets.0.id', $id);
        $this->postJson('/studio/media/live', ['asset_id' => $id])->assertOk();
        $this->deleteJson('/studio/media/live')->assertOk();
        $this->deleteJson('/studio/media/assets/'.$id)->assertConflict();
    }

    public function test_unrelated_accounts_cannot_read_or_modify_workspace_content(): void
    {
        $owner = $this->owner();
        $item = $this->postJson('/studio/items', $this->graphic('Private'))->json('id');
        $group = $this->postJson('/studio/transcribe/groups', ['name' => 'Private meeting'])->json('id');
        $this->actingAs(User::factory()->create());
        $this->getJson('/studio/library')->assertJsonCount(0, 'items');
        $this->putJson('/studio/items/'.$item, $this->graphic('Other'))->assertNotFound();
        $this->deleteJson('/studio/items/'.$item)->assertNotFound();
        $this->getJson('/studio/transcribe/groups')->assertExactJson([]);
        $this->postJson('/studio/transcribe/groups/'.$group.'/capture', ['client_id' => (string) Str::uuid()])->assertNotFound();
        $this->patchJson('/studio/team/members/'.$owner->id, ['is_active' => false])->assertNotFound();
    }

    public function test_shared_transcription_has_one_capture_per_group_and_independent_parallel_sessions(): void
    {
        $owner = $this->owner();
        $member = $this->member($owner);
        $group = $this->postJson('/studio/transcribe/groups', ['name' => 'Owner meeting'])->json('id');
        $client = (string) Str::uuid();
        $this->postJson('/studio/transcribe/groups/'.$group.'/capture', ['client_id' => $client])->assertOk();
        $this->actingAs($member);
        $this->getJson('/studio/transcribe/groups')->assertJsonPath('0.capture.name', $owner->name);
        $this->postJson('/studio/transcribe/groups/'.$group.'/capture', ['client_id' => (string) Str::uuid()])->assertConflict();
        $this->deleteJson('/studio/transcribe/groups/'.$group)->assertConflict();
        $second = $this->postJson('/studio/transcribe/groups', ['name' => 'Member meeting'])->json('id');
        $this->assertDatabaseHas('transcript_groups', ['id' => $second, 'user_id' => $owner->id]);
        $this->postJson('/studio/transcribe/groups/'.$second.'/capture', ['client_id' => (string) Str::uuid()])->assertOk();
        $entry = ['id' => (string) Str::uuid(), 'session_id' => (string) Str::uuid(), 'capture_id' => $client, 'sequence' => 0, 'body' => 'Shared confirmed words.', 'language' => 'en-US', 'captured_at' => now()->toISOString()];
        $this->postJson('/studio/transcribe/groups/'.$group.'/entries', ['entries' => [$entry]])->assertConflict();
        $this->actingAs($owner);
        $this->postJson('/studio/transcribe/groups/'.$group.'/entries', ['entries' => [$entry]])->assertOk();
        $this->actingAs($member);
        $this->getJson('/studio/transcribe/groups')->assertJsonFragment(['body' => 'Shared confirmed words.']);
        $this->travel(91)->seconds();
        $this->postJson('/studio/transcribe/groups/'.$group.'/capture', ['client_id' => (string) Str::uuid()])->assertOk();
    }

    public function test_revocation_blocks_existing_sessions_invalidates_output_and_keeps_shared_content(): void
    {
        $owner = $this->owner();
        $member = $this->member($owner);
        $token = StudioState::forUser($member)->output_token;
        $this->actingAs($member);
        $group = $this->postJson('/studio/transcribe/groups', ['name' => 'Retained'])->json('id');
        $this->postJson('/studio/transcribe/groups/'.$group.'/capture', ['client_id' => (string) Str::uuid()])->assertOk();
        $this->actingAs($owner);
        $this->patchJson('/studio/team/members/'.$member->id, ['is_active' => false])->assertOk();
        $this->getJson('/output/'.$token.'/state')->assertNotFound();
        $this->assertDatabaseCount('transcript_captures', 0);
        $this->getJson('/studio/transcribe/groups')->assertJsonPath('0.id', $group);
        $this->actingAs($member->fresh());
        $this->getJson('/studio/library')->assertForbidden();
        $this->actingAs($owner);
        $this->patchJson('/studio/team/members/'.$member->id, ['is_active' => true])->assertOk();
        $this->actingAs($member->fresh());
        $this->getJson('/studio/library')->assertOk();
        $this->assertNotSame($token, StudioState::forUser($member->fresh())->output_token);
    }

    public function test_shared_logos_are_available_to_members_but_not_unrelated_workspaces(): void
    {
        $owner = $this->owner();
        $member = $this->member($owner);
        $logo = LogoAsset::create(['name' => 'Shared logo', 'path' => 'logos/team.png']);
        $this->actingAs($member);
        $this->getJson('/studio/library')->assertJsonPath('logos.0.id', $logo->id);
        $graphic = $this->graphic('Shared logo words');
        $graphic['config']['logo_id'] = $logo->id;
        $this->postJson('/studio/live', $graphic)->assertOk();
        $this->actingAs(User::factory()->create());
        $this->getJson('/studio/library')->assertJsonCount(0, 'logos');
        $this->postJson('/studio/live', $graphic)->assertUnprocessable();
    }

    public function test_expired_and_cancelled_invitations_cannot_be_used(): void
    {
        $this->owner();
        $invite = $this->postJson('/studio/team/invitations', ['email' => 'expired@example.test'])->json();
        DB::table('team_invitations')->where('id', $invite['id'])->update(['expires_at' => now()->subMinute()]);
        $this->get($invite['url'])->assertNotFound();
        $invite = $this->postJson('/studio/team/invitations', ['email' => 'cancelled@example.test'])->json();
        $this->deleteJson('/studio/team/invitations/'.$invite['id'])->assertOk();
        $this->get($invite['url'])->assertNotFound();
    }
}
