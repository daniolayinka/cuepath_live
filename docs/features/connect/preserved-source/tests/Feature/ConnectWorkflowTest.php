<?php

namespace Tests\Feature;

use App\ConnectProduction;
use App\Models\ConnectCommunity;
use App\Models\ConnectMeeting;
use App\Models\ConnectMembership;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ConnectWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['connect.participant_limit' => 5]);
    }

    private function community(): array
    {
        DB::table('billing_plans')->insertOrIgnore(['slug' => 'premium', 'name' => 'Premium', 'monthly_amount' => 100, 'annual_amount' => 1000, 'storage_bytes' => 1000000, 'additional_members' => 2, 'features' => json_encode(['team', 'connect'])]);
        $owner = User::factory()->create(['billing_plan_slug' => 'premium']);
        $community = ConnectCommunity::create(['workspace_id' => $owner->id, 'name' => 'Global Community', 'slug' => 'global-'.Str::lower(Str::random(8))]);

        return [$owner, $community];
    }

    private function meeting(ConnectCommunity $community, User $owner): ConnectMeeting
    {
        StudioState::forUser($owner);

        return $community->meetings()->create(['title' => 'Community Meeting', 'status' => 'active', 'generation' => (string) Str::uuid(), 'studio_user_id' => $owner->id, 'capacity' => 5, 'started_at' => now()]);
    }

    private function participant(ConnectMeeting $meeting, string $status = 'watching'): array
    {
        $user = User::factory()->create();
        ConnectMembership::create(['community_id' => $meeting->community_id, 'user_id' => $user->id]);
        $participant = $meeting->participations()->create(['user_id' => $user->id, 'connection_id' => (string) Str::uuid(), 'media_generation' => (string) Str::uuid(), 'status' => $status, 'last_seen_at' => now(), 'consented_at' => $status === 'ready' ? now() : null]);

        return [$user, $participant];
    }

    private function media(): void
    {
        config(['connect.media_url' => 'https://media.example.test', 'connect.media_secret' => str_repeat('s', 40)]);
        Http::fake(['media.example.test/*' => Http::response(['accepted' => true, 'revoked' => true, 'ready' => true])]);
    }

    public function test_creation_requires_premium_and_only_one_community_is_allowed(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->postJson('/studio/connect/communities', ['name' => 'First', 'slug' => 'first'])->assertForbidden();
        $owner->billing_plan_slug = 'premium';
        $owner->save();
        DB::table('billing_plans')->insert(['slug' => 'premium', 'name' => 'Premium', 'monthly_amount' => 100, 'annual_amount' => 1000, 'storage_bytes' => 1000000, 'additional_members' => 2, 'features' => json_encode(['team', 'connect'])]);
        $this->postJson('/studio/connect/communities', ['name' => 'First', 'slug' => 'first'])->assertCreated()->assertJsonPath('source_id', 'community-feed:1');
        $this->assertDatabaseHas('connect_memberships', ['community_id' => 1, 'user_id' => $owner->id, 'status' => 'active']);
        $this->get('/connect')->assertRedirect('/connect/communities/first');
        $this->get('/connect/communities/first')->assertInertia(fn ($page) => $page->component('ConnectCommunity')->where('member', true));
        $this->postJson('/studio/connect/communities', ['name' => 'Second', 'slug' => 'second'])->assertConflict();
    }

    public function test_community_home_lists_current_meetings_and_member_names_only(): void
    {
        [$owner, $community] = $this->community();
        ConnectMembership::create(['community_id' => $community->id, 'user_id' => $owner->id]);
        $active = $this->meeting($community, $owner);
        $community->meetings()->create(['title' => 'Upcoming service', 'status' => 'scheduled', 'generation' => (string) Str::uuid(), 'capacity' => 5, 'scheduled_at' => now()->addDay()]);
        $community->meetings()->create(['title' => 'Past service', 'status' => 'ended', 'generation' => (string) Str::uuid(), 'capacity' => 5]);
        $suspended = User::factory()->create();
        ConnectMembership::create(['community_id' => $community->id, 'user_id' => $suspended->id, 'status' => 'suspended']);
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get('/connect/communities/'.$community->slug)
            ->assertInertia(fn ($page) => $page->where('member', false)->where('members', null)->has('meetings', 0));
        $this->actingAs($owner)->get('/connect')->assertRedirect('/connect/communities/'.$community->slug);
        $this->get('/connect/communities/'.$community->slug)->assertInertia(fn ($page) => $page
            ->component('ConnectCommunity')->has('meetings', 2)->where('community.active_meeting.id', $active->id)
            ->where('members.total', 1)->where('members.data.0.name', $owner->name)->missing('members.data.0.email'));
    }

    public function test_membership_is_immediate_and_never_grants_workspace_or_production_access(): void
    {
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $member = User::factory()->create();
        $this->actingAs($member)->postJson('/connect/communities/'.$community->slug.'/join')->assertOk()->assertJsonPath('status', 'active');
        $this->assertNull($member->fresh()->account_owner_id);
        $this->getJson('/studio/connect/communities/'.$community->id.'/state')->assertForbidden();
        $this->postJson('/studio/connect/meetings/'.$meeting->id.'/production', ['action' => 'off_air', 'command_id' => (string) Str::uuid(), 'expected_revision' => 0])->assertForbidden();
    }

    public function test_only_one_active_meeting_can_start_and_it_binds_the_starting_operators_output(): void
    {
        [$owner, $community] = $this->community();
        $this->meeting($community, $owner);
        $next = $community->meetings()->create(['title' => 'Next', 'generation' => (string) Str::uuid(), 'capacity' => 5]);
        $this->actingAs($owner)->postJson('/studio/connect/meetings/'.$next->id.'/start')->assertConflict();
        $this->assertSame('scheduled', $next->fresh()->status);
    }

    public function test_five_is_a_configurable_test_capacity_and_does_not_limit_community_membership(): void
    {
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        for ($i = 0; $i < 5; $i++) {
            [$user] = $this->participant($meeting);
        }
        $sixth = User::factory()->create();
        $this->actingAs($sixth)->postJson('/connect/communities/'.$community->slug.'/join')->assertOk();
        $id = (string) Str::uuid();
        $this->postJson('/connect/meetings/'.$meeting->id.'/join', ['connection_id' => $id])->assertConflict();
        $this->assertDatabaseCount('connect_memberships', 6);
        $meeting->update(['capacity' => 6]);
        $this->postJson('/connect/meetings/'.$meeting->id.'/join', ['connection_id' => $id])->assertOk();
    }

    public function test_a_member_cannot_join_a_meeting_in_another_community_or_publish_without_approval(): void
    {
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->getJson('/connect/meetings/'.$meeting->id.'/state')->assertForbidden();
        [$member, $participant] = $this->participant($meeting);
        $this->actingAs($member)->postJson('/connect/meetings/'.$meeting->id.'/credentials', ['capability' => 'contribution', 'connection_id' => $participant->connection_id])->assertForbidden();
        $this->postJson('/connect/meetings/'.$meeting->id.'/ready', ['connection_id' => $participant->connection_id, 'consent' => true])->assertConflict();
    }

    public function test_approval_is_private_and_a_signed_matching_commit_is_required_to_go_on_air(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $meeting->update(['media_status' => 'ready', 'media_heartbeat_at' => now()]);
        [$member, $participant] = $this->participant($meeting, 'requested');
        $this->actingAs($owner)->postJson('/studio/connect/meetings/'.$meeting->id.'/requests/'.$participant->id, ['action' => 'approve'])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertNull(StudioState::forUser($owner)->community_feed);
        $this->actingAs($member)->postJson('/connect/meetings/'.$meeting->id.'/ready', ['connection_id' => $participant->connection_id, 'consent' => true])->assertOk();
        $command = (string) Str::uuid();
        $this->actingAs($owner)->postJson('/studio/connect/meetings/'.$meeting->id.'/production', ['action' => 'take', 'participation_id' => $participant->id, 'command_id' => $command, 'expected_revision' => 0])->assertStatus(202);
        $this->assertSame('take_pending', $participant->fresh()->status);
        $this->assertNull(StudioState::forUser($owner)->community_feed);
        $event = ['event_id' => (string) Str::uuid(), 'meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'command_id' => $command, 'revision' => 1, 'type' => 'committed', 'output_ready' => true, 'private_routes_excluded' => true];
        $this->postJson('/connect/media/events', $event)->assertUnauthorized();
        app(ConnectProduction::class)->acknowledge($event);
        $this->assertSame('on_air', $participant->fresh()->status);
        $this->assertSame($participant->id, StudioState::forUser($owner)->community_feed['participation_id']);
        app(ConnectProduction::class)->acknowledge($event);
        $this->assertDatabaseCount('connect_media_events', 1);
    }

    public function test_off_air_supersedes_a_pending_take_and_stale_acknowledgements_cannot_reopen_it(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $meeting->update(['media_status' => 'ready', 'media_heartbeat_at' => now()]);
        [$user, $participant] = $this->participant($meeting, 'ready');
        $take = app(ConnectProduction::class)->command($owner, $meeting, ['action' => 'take', 'participation_id' => $participant->id, 'command_id' => (string) Str::uuid(), 'expected_revision' => 0]);
        app(ConnectProduction::class)->command($owner, $meeting, ['action' => 'off_air', 'command_id' => (string) Str::uuid(), 'expected_revision' => 1]);
        $this->assertSame('superseded', $take->fresh()->status);
        $this->expectException(HttpException::class);
        app(ConnectProduction::class)->acknowledge(['event_id' => (string) Str::uuid(), 'meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'command_id' => $take->id, 'revision' => 1, 'type' => 'committed', 'output_ready' => true, 'private_routes_excluded' => true]);
    }

    public function test_live_controls_fail_closed_when_media_is_unconfigured(): void
    {
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        [$user, $participant] = $this->participant($meeting, 'ready');
        $this->actingAs($owner)->postJson('/studio/connect/meetings/'.$meeting->id.'/production', ['action' => 'take', 'participation_id' => $participant->id, 'command_id' => (string) Str::uuid(), 'expected_revision' => 0])->assertStatus(503);
        $this->assertDatabaseCount('connect_production_commands', 0);
        $this->assertSame('ready', $participant->fresh()->status);
    }

    public function test_removed_members_cannot_rejoin_or_read_meeting_state(): void
    {
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        [$member, $participant] = $this->participant($meeting);
        $membership = ConnectMembership::where('user_id', $member->id)->firstOrFail();
        $this->actingAs($owner)->patchJson('/studio/connect/communities/'.$community->id.'/members/'.$membership->id, ['status' => 'suspended'])->assertOk();
        $this->actingAs($member)->postJson('/connect/communities/'.$community->slug.'/join')->assertForbidden();
        $this->getJson('/connect/meetings/'.$meeting->id.'/state')->assertForbidden();
        $this->assertTrue($member->fresh()->is_active);
    }

    public function test_signed_webhooks_reject_bad_signatures_and_accept_an_exact_matching_commit(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $meeting->update(['media_status' => 'ready', 'media_heartbeat_at' => now()]);
        [$member, $participant] = $this->participant($meeting, 'ready');
        $command = app(ConnectProduction::class)->command($owner, $meeting, ['action' => 'take', 'participation_id' => $participant->id, 'command_id' => (string) Str::uuid(), 'expected_revision' => 0]);
        $event = ['event_id' => (string) Str::uuid(), 'meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'command_id' => $command->id, 'revision' => 1, 'type' => 'committed', 'output_ready' => true, 'private_routes_excluded' => true];
        $body = json_encode($event);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'./connect/media/events.'.$body, config('connect.media_secret'));
        $this->call('POST', '/connect/media/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CONNECT_TIMESTAMP' => $timestamp, 'HTTP_X_CONNECT_SIGNATURE' => $signature], $body)->assertOk();
        $this->assertSame('on_air', $participant->fresh()->status);
        $this->call('POST', '/connect/media/events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CONNECT_TIMESTAMP' => $timestamp, 'HTTP_X_CONNECT_SIGNATURE' => str_repeat('0', 64)], $body)->assertUnauthorized();
    }

    public function test_new_approved_contributor_does_not_replace_the_current_speaker_until_commit(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $meeting->update(['media_status' => 'ready', 'media_heartbeat_at' => now()]);
        [$a, $first] = $this->participant($meeting, 'on_air');
        [$b, $second] = $this->participant($meeting, 'requested');
        $this->actingAs($owner)->postJson('/studio/connect/meetings/'.$meeting->id.'/requests/'.$second->id, ['action' => 'approve'])->assertOk();
        $this->assertSame('on_air', $first->fresh()->status);
        $this->assertSame('approved', $second->fresh()->status);
        $this->actingAs($b)->postJson('/connect/meetings/'.$meeting->id.'/ready', ['connection_id' => $second->connection_id, 'consent' => true])->assertOk();
        $command = app(ConnectProduction::class)->command($owner, $meeting, ['action' => 'take', 'participation_id' => $second->id, 'command_id' => (string) Str::uuid(), 'expected_revision' => 0]);
        $this->assertSame('on_air', $first->fresh()->status);
        app(ConnectProduction::class)->acknowledge(['event_id' => (string) Str::uuid(), 'meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'command_id' => $command->id, 'revision' => 1, 'type' => 'committed', 'output_ready' => true, 'private_routes_excluded' => true]);
        $this->assertSame('watching', $first->fresh()->status);
        $this->assertSame('on_air', $second->fresh()->status);
        $this->assertSame(1, $meeting->participations()->where('status', 'on_air')->count());
    }

    public function test_suspending_a_membership_keeps_the_account_and_other_communities_usable(): void
    {
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        [$member, $participant] = $this->participant($meeting);
        [$otherOwner, $other] = $this->community();
        ConnectMembership::create(['community_id' => $other->id, 'user_id' => $member->id]);
        $membership = ConnectMembership::where('community_id', $community->id)->where('user_id', $member->id)->firstOrFail();
        $this->actingAs($owner)->patchJson('/studio/connect/communities/'.$community->id.'/members/'.$membership->id, ['status' => 'suspended'])->assertOk();
        $this->actingAs($member)->get('/connect/communities/'.$other->slug)->assertOk();
        $this->assertTrue($member->fresh()->is_active);
    }

    public function test_ready_requires_verified_provider_tracks_and_consent(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        [$member, $participant] = $this->participant($meeting, 'approved');
        $this->actingAs($member)->postJson('/connect/meetings/'.$meeting->id.'/ready', ['connection_id' => $participant->connection_id, 'consent' => false])->assertUnprocessable();
        Http::swap(new Factory);
        Http::fake(['media.example.test/*' => Http::response(['ready' => false])]);
        $this->postJson('/connect/meetings/'.$meeting->id.'/ready', ['connection_id' => $participant->connection_id, 'consent' => true])->assertConflict();
        $this->assertSame('approved', $participant->fresh()->status);
    }

    public function test_development_limit_is_not_a_production_default(): void
    {
        config(['connect.participant_limit' => null]);
        [$owner, $community] = $this->community();
        $this->actingAs($owner)->postJson('/studio/connect/communities/'.$community->id.'/meetings', ['title' => 'Capacity missing'])->assertStatus(503);
        $this->assertDatabaseCount('connect_meetings', 0);
    }

    public function test_send_live_stages_the_prepared_composition_until_confirmed_inclusion(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $meeting->update(['media_status' => 'ready', 'media_heartbeat_at' => now()]);
        [$member, $participant] = $this->participant($meeting, 'ready');
        $snapshot = ['kind' => 'song', 'body' => 'Prepared words', 'layout' => 'quarter', 'background' => '#112233', 'foreground' => '#FFFFFF'];
        $command = (string) Str::uuid();
        $this->actingAs($owner)->postJson('/studio/connect/meetings/'.$meeting->id.'/production', ['command_id' => $command, 'action' => 'take', 'participation_id' => $participant->id, 'expected_revision' => 0, 'snapshot' => $snapshot, 'composition' => ['clear_ticker' => true]])->assertStatus(202);
        $this->assertNull(StudioState::forUser($owner)->snapshot);
        app(ConnectProduction::class)->acknowledge(['event_id' => (string) Str::uuid(), 'meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'command_id' => $command, 'revision' => 1, 'type' => 'committed', 'output_ready' => true, 'private_routes_excluded' => true]);
        $this->assertSame('Prepared words', StudioState::forUser($owner)->snapshot['body']);
        $this->assertSame($participant->id, StudioState::forUser($owner)->community_feed['participation_id']);
    }

    public function test_expired_commands_cannot_issue_a_successful_on_air_acknowledgement(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $meeting->update(['media_status' => 'ready', 'media_heartbeat_at' => now()]);
        [$member, $participant] = $this->participant($meeting, 'ready');
        $command = app(ConnectProduction::class)->command($owner, $meeting, ['action' => 'take', 'participation_id' => $participant->id, 'command_id' => (string) Str::uuid(), 'expected_revision' => 0]);
        $this->travel(11)->seconds();
        $this->expectException(HttpException::class);
        app(ConnectProduction::class)->acknowledge(['event_id' => (string) Str::uuid(), 'meeting_id' => $meeting->id, 'generation' => $meeting->generation, 'command_id' => $command->id, 'revision' => 1, 'type' => 'committed', 'output_ready' => true, 'private_routes_excluded' => true]);
    }

    public function test_compositor_uses_built_assets_without_a_hot_reload_client(): void
    {
        $this->media();
        [$owner, $community] = $this->community();
        $meeting = $this->meeting($community, $owner);
        $url = URL::temporarySignedRoute('connect.render', now()->addMinutes(5), ['meeting' => $meeting->id, 'kind' => 'feed']);
        $this->get($url)->assertOk()->assertSee('/build/assets/', false)->assertDontSee('/@vite/client', false);
    }
}
