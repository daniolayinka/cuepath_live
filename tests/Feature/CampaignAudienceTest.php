<?php

namespace Tests\Feature;

use App\CampaignAudience;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CampaignAudienceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['inertia.ssr.enabled' => false]);
    }

    public function test_subscription_segments_distinguish_current_paid_renewals_expired_and_gift_access(): void
    {
        $renewing = $this->customer(['paid_until' => now()->addDays(3)]);
        $paid = $this->customer(['paid_until' => now()->addDays(20)]);
        $expired = $this->customer(['paid_until' => now()->subDays(3)]);
        $older = $this->customer(['paid_until' => now()->subDays(15)]);
        $longExpired = $this->customer(['paid_until' => now()->subDays(45)]);
        $gift = $this->customer(['paid_until' => now()->subDays(3), 'complimentary_until' => now()->addMonth()]);
        $free = $this->customer();
        $this->assertEqualsCanonicalizing([$renewing->id, $paid->id], $this->ids(['subscription' => 'active_paid']));
        $this->assertSame([$renewing->id], $this->ids(['subscription' => 'renewal_due']));
        $this->assertSame([$expired->id], $this->ids(['subscription' => 'expired_1_7']));
        $this->assertSame([$older->id], $this->ids(['subscription' => 'expired_8_30']));
        $this->assertSame([$longExpired->id], $this->ids(['subscription' => 'expired_30_plus']));
        $this->assertSame([$free->id], $this->ids(['subscription' => 'free']));
        $this->assertContains($gift->id, $this->ids());
    }

    public function test_role_plan_tags_and_manual_account_filters_combine_without_crossing_workspace_status(): void
    {
        $owner = $this->customer(['paid_until' => now()->addMonth(), 'billing_plan_slug' => 'events', 'customer_tags' => ['church', 'events']]);
        $member = $this->customer(['account_owner_id' => $owner->id, 'customer_tags' => ['church']]);
        $this->customer(['customer_tags' => ['education']]);
        $this->assertSame([$owner->id], $this->ids(['subscription' => 'active_paid', 'plan_slugs' => ['events'], 'tags_any' => ['church'], 'user_ids' => [$owner->id]]));
        $this->assertSame([$member->id], $this->ids(['workspace_role' => 'members', 'subscription' => 'active_paid', 'plan_slugs' => ['events']]));
        $owner->is_active = false;
        $owner->save();
        $this->assertSame([], $this->ids(['workspace_role' => 'members']));
    }

    public function test_unverified_staff_opt_outs_and_suppressed_addresses_are_excluded_even_with_manual_ids(): void
    {
        $valid = $this->customer();
        $staff = $this->customer(['staff_role' => 'marketing_executive']);
        $unverified = $this->customer(['email_verified_at' => null]);
        $optout = $this->customer(['marketing_opt_in' => false]);
        $suspended = $this->customer(['is_active' => false]);
        $suppressed = $this->customer();
        DB::table('email_suppressions')->insert(['email' => strtolower($suppressed->email), 'reason' => 'complaint', 'created_at' => now()]);
        $this->assertSame([$valid->id], $this->ids(['user_ids' => [$valid->id, $staff->id, $unverified->id, $optout->id, $suspended->id, $suppressed->id]]));
    }

    public function test_activity_uses_recorded_events_and_inactive_requires_sufficient_tracking_history(): void
    {
        $active = $this->customer(['created_at' => now()->subDays(45)]);
        $inactive = $this->customer(['created_at' => now()->subDays(45)]);
        $this->event($active->id, 'studio_used', now()->subDay());
        $this->assertSame([$active->id], $this->ids(['activity' => 'active_30']));
        $this->assertSame([], $this->ids(['activity' => 'inactive_30']));
        $this->event($inactive->id, 'studio_opened', now()->subDays(40));
        $this->assertSame([$inactive->id], $this->ids(['activity' => 'inactive_30']));
    }

    public function test_saved_segments_are_versioned_and_restricted_to_sending_administrators(): void
    {
        $admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($admin)->withSession(['admin_verification' => ['user_id' => $admin->id, 'version' => 0, 'verified_at' => now()->timestamp]]);
        $rules = [...app(CampaignAudience::class)->defaults(), 'subscription' => 'renewal_due'];
        $this->post('/admin/campaigns/segments', ['name' => 'Renewal reminder', 'version' => 0, 'rules' => $rules])->assertRedirect();
        $segment = DB::table('campaign_segments')->first();
        $this->assertSame('renewal_due', json_decode($segment->rules, true)['subscription']);
        $this->put('/admin/campaigns/segments/'.$segment->id, ['name' => 'Renewal reminder', 'version' => 1, 'rules' => [...$rules, 'activity' => 'active_30']])->assertRedirect();
        $this->putJson('/admin/campaigns/segments/'.$segment->id, ['name' => 'Renewal reminder', 'version' => 1, 'rules' => $rules])->assertUnprocessable()->assertJsonValidationErrors('version');
        $editor = User::factory()->create(['staff_role' => 'marketing_executive']);
        $this->actingAs($editor)->withSession(['admin_verification' => ['user_id' => $editor->id, 'version' => 0, 'verified_at' => now()->timestamp]])
            ->post('/admin/campaigns/segments', ['name' => 'Not allowed', 'version' => 0, 'rules' => $rules])->assertForbidden();
    }

    /** @param array<string, mixed> $state */
    private function customer(array $state = []): User
    {
        return User::factory()->create(['marketing_opt_in' => true, ...$state]);
    }

    /** @param array<string, mixed> $rules @return array<int, int> */
    private function ids(array $rules = []): array
    {
        return app(CampaignAudience::class)->query($rules)->orderBy('users.id')->pluck('users.id')->all();
    }

    private function event(int $userId, string $event, \DateTimeInterface $time): void
    {
        DB::table('customer_journey_events')->insert(['user_id' => $userId, 'event' => $event, 'context' => '{}', 'occurred_at' => $time]);
    }
}
