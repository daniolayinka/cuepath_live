<?php

namespace Tests\Feature;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\User;
use App\WorkspaceAccess;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PlanAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.enforce' => true, 'billing.bible_enabled' => false]);
        Event::fake([LiveStateChanged::class]);
    }

    private function paid(): User
    {
        return User::factory()->create(['paid_until' => now()->addMonth()]);
    }

    public function test_free_has_working_bible_but_direct_requests_cannot_unlock_paid_features(): void
    {
        config(['billing.bible_enabled' => true]);
        $user = User::factory()->create();
        $this->actingAs($user);
        $song = GraphicItem::factory()->create(['kind' => 'song', 'user_id' => $user->id]);
        $paidItem = GraphicItem::factory()->create(['kind' => 'excerpt', 'user_id' => $user->id]);
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('plan.plan', 'free')->where('plan.features.song', false)->where('plan.features.bible', true)->where('plan.features.video', false)->etc());
        $this->patchJson('/studio/items/'.$song->id.'/content', ['title' => 'Free song', 'artist' => 'Artist', 'lyrics' => "Verse one\n\nVerse two"])->assertForbidden();
        Http::fake(['*/available_translations.json' => Http::response(['translations' => []])]);
        $this->getJson('/studio/bible/translations')->assertOk();
        $state = StudioState::forUser($user);
        $state->update(['snapshot' => ['kind' => 'bible', 'body' => 'Fixture passage']]);
        $this->getJson('/output/'.$state->output_token.'/state')->assertOk()->assertJsonPath('snapshot.body', 'Fixture passage');
        $this->deleteJson('/studio/live')->assertOk();
        $this->getJson('/output/'.$state->output_token.'/state')->assertOk()->assertJsonPath('snapshot', null);
        foreach (['/studio/media/uploads', '/studio/ticker/live', '/studio/transcribe/groups', '/studio/team/invitations', '/studio/songs/import', '/studio/logos'] as $url) {
            $this->postJson($url, ['plan' => 'paid', 'paid_until' => '2099-01-01'])->assertForbidden();
        }
        $this->putJson('/studio/branding', ['plan' => 'paid'])->assertForbidden();
        $this->postJson('/studio/items', ['kind' => 'excerpt', 'plan' => 'paid'])->assertForbidden();
        $this->putJson('/studio/items/'.$song->id, ['kind' => 'excerpt'])->assertForbidden();
        $this->deleteJson('/studio/items/'.$paidItem->id)->assertForbidden();
        $this->postJson('/studio/live', ['kind' => 'excerpt', 'plan' => 'paid'])->assertForbidden();
        $this->assertNull($user->fresh()->paid_until);
    }

    public function test_members_inherit_the_owner_plan_and_lose_collaboration_when_it_expires(): void
    {
        $owner = $this->paid();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $access = app(WorkspaceAccess::class);
        config(['billing.bible_enabled' => true]);
        $this->assertTrue($access->allows($member, 'bible'));
        $this->assertTrue($access->allows($owner, 'song'));
        $this->assertTrue($access->allows($member, 'video'));
        $owner->paid_until = now()->subSecond();
        $owner->save();
        $this->actingAs($member)->getJson('/studio/library')->assertForbidden();
        $this->assertFalse($access->allows($member, 'bible'));
        $this->assertTrue($access->allows($owner, 'bible'));
        $this->assertFalse($access->allows($member, 'song'));
        $this->assertFalse($access->allows($owner, 'song'));
    }

    public function test_disabled_bible_is_unavailable_even_on_paid(): void
    {
        $owner = $this->paid();
        $this->actingAs($owner)->getJson('/studio/bible/translations')->assertForbidden();
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('plan.features.bible', false)->where('plan.features.video', true)->etc());
    }

    public function test_pending_invitations_and_active_members_reserve_the_two_seats(): void
    {
        $owner = $this->paid();
        $this->actingAs($owner);
        $first = $this->postJson('/studio/team/invitations', ['email' => 'one@example.test'])->assertCreated()->json();
        $second = $this->postJson('/studio/team/invitations', ['email' => 'two@example.test'])->assertCreated()->json();
        $this->postJson('/studio/team/invitations', ['email' => 'three@example.test'])->assertUnprocessable();
        $this->deleteJson('/studio/team/invitations/'.$first['id'])->assertOk();
        $this->postJson('/studio/team/invitations', ['email' => 'three@example.test'])->assertCreated();
        $oldMember = User::factory()->create(['account_owner_id' => $owner->id, 'is_active' => false]);
        $this->patchJson('/studio/team/members/'.$oldMember->id, ['is_active' => true])->assertUnprocessable();
        $this->assertFalse($oldMember->fresh()->is_active);
        $this->assertDatabaseHas('team_invitations', ['id' => $second['id'], 'accepted_at' => null]);
    }

    public function test_invitation_acceptance_rechecks_subscription_and_available_seats(): void
    {
        $owner = $this->paid();
        $invite = $this->actingAs($owner)->postJson('/studio/team/invitations', ['email' => 'join@example.test'])->assertCreated()->json();
        User::factory()->count(2)->create(['account_owner_id' => $owner->id]);
        $path = parse_url($invite['url'], PHP_URL_PATH);
        $body = ['name' => 'Invited member', 'password' => 'Strong-password-123', 'password_confirmation' => 'Strong-password-123'];
        $this->post($path, $body)->assertUnprocessable();
        $owner->paid_until = now()->subSecond();
        $owner->save();
        $this->post($path, $body)->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'join@example.test']);
    }

    public function test_storage_is_reserved_per_workspace_and_cannot_exceed_two_gb(): void
    {
        Storage::fake('r2');
        config(['filesystems.disks.r2.key' => 'key', 'filesystems.disks.r2.secret' => 'secret', 'filesystems.disks.r2.bucket' => 'bucket', 'filesystems.disks.r2.endpoint' => 'https://r2.example.test', 'media.library_limit_bytes' => 2000000000]);
        Storage::disk('r2')->buildTemporaryUploadUrlsUsing(fn () => ['url' => 'https://upload.example.test', 'headers' => []]);
        $other = $this->paid();
        MediaAsset::create(['group_id' => $this->mediaGroupId('video', $other->id), 'id' => (string) Str::uuid(), 'user_id' => $other->id, 'title' => 'Other workspace', 'kind' => 'video', 'source' => 'r2', 'status' => 'uploading', 'size' => 2000000000]);
        $owner = $this->paid();
        StudioState::forUser($owner);
        $this->actingAs($owner)->postJson('/studio/media/uploads', ['group_id' => $this->mediaGroupId('video'), 'title' => 'My video', 'size' => 100, 'content_type' => 'video/mp4'])->assertCreated();
        MediaAsset::create(['group_id' => $this->mediaGroupId('video', $owner->id), 'id' => (string) Str::uuid(), 'user_id' => $owner->id, 'title' => 'Reserved', 'kind' => 'video', 'source' => 'r2', 'status' => 'uploading', 'size' => 1999999900]);
        $this->postJson('/studio/media/uploads', ['group_id' => $this->mediaGroupId('video'), 'title' => 'Over limit', 'size' => 1, 'content_type' => 'video/mp4'])->assertUnprocessable();
        $this->assertSame(2000000000, app(WorkspaceAccess::class)->usedStorage($owner));
    }

    public function test_expiry_hides_paid_live_output_even_when_the_content_revision_is_unchanged(): void
    {
        $owner = $this->paid();
        $state = StudioState::forUser($owner);
        $state->update(['snapshot' => ['kind' => 'excerpt', 'body' => 'Paid words'], 'background' => ['id' => 'some-media'], 'ticker' => ['body' => 'Paid ticker'], 'revision' => 7]);
        $before = $state->livePayload();
        $owner->paid_until = now()->subSecond();
        $owner->save();
        $this->getJson('/output/'.$state->output_token.'/state?revision=7&entitlement='.$before['entitlement'])->assertOk()->assertJsonPath('snapshot', null)->assertJsonPath('background', null)->assertJsonPath('ticker', null)->assertJsonPath('entitlement', 'free-no-bible')->assertJsonMissing(['unchanged' => true]);
        $this->assertSame('Paid words', $state->fresh()->snapshot['body']);
        $event = new LiveStateChanged($state->output_token, ['snapshot' => ['kind' => 'excerpt', 'body' => 'Stale broadcast'], 'revision' => 7]);
        $this->assertNull($event->broadcastWith()['snapshot']);
    }

    public function test_free_cannot_obtain_uploaded_files_through_an_existing_output_link(): void
    {
        $owner = $this->paid();
        $asset = MediaAsset::create(['group_id' => $this->mediaGroupId('image', $owner->id), 'id' => (string) Str::uuid(), 'user_id' => $owner->id, 'title' => 'Private image', 'kind' => 'image', 'source' => 'r2', 'status' => 'ready', 'size' => 100]);
        $state = StudioState::forUser($owner);
        $state->update(['background' => ['id' => $asset->id, 'source' => 'r2']]);
        $owner->paid_until = now()->subSecond();
        $owner->save();
        $this->get('/output/'.$state->output_token.'/media/'.$asset->id)->assertForbidden();
    }
}
