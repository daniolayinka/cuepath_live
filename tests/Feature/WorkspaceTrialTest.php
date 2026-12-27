<?php

namespace Tests\Feature;

use App\Models\User;
use App\WorkspaceAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkspaceTrialTest extends TestCase
{
    public function test_trial_is_owner_activated_once_shared_and_expires_after_two_calendar_months(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['billing.enforce' => true, 'billing.bible_enabled' => true]);
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2027-12-31 12:00:00 UTC'));
        $legacy = User::factory()->create();
        $this->actingAs($legacy)->post('/billing/trial')->assertForbidden();
        $owner = User::factory()->create(['trial_eligible' => true]);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $access = app(WorkspaceAccess::class);
        $this->actingAs($member)->post('/billing/trial')->assertForbidden();
        $this->assertTrue($access->summary($owner)['trial']['can_start']);
        $this->assertFalse($access->allows($owner, 'song'));
        $this->actingAs($owner)->post('/billing/trial')->assertRedirect('/billing');
        $this->travel(1)->day();
        $this->post('/billing/trial')->assertRedirect('/billing');
        $this->assertSame('2028-02-29 12:00:00', $owner->refresh()->trial_ends_at->toDateTimeString());
        $this->assertSame($access->summary($owner)['trial'], $access->summary($member)['trial']);
        $this->assertTrue($access->allows($member, 'team'));
        $this->assertTrue($access->allows($member, 'song'));
        $this->travelTo($owner->trial_ends_at);
        $this->post('/billing/trial')->assertConflict();
        $this->assertTrue($access->allows($owner, 'bible'));
        $this->assertFalse($access->allows($owner, 'song'));
        $this->assertFalse($access->allows($member, 'team'));
        foreach (['paid_until', 'complimentary_until'] as $field) {
            $owner->forceFill([$field => now()->addDay()])->save();
            $this->assertTrue($access->allows($member, 'song'));
            $owner->forceFill([$field => null])->save();
        }
        $this->assertDatabaseCount('billing_payments', 0);
        Http::assertNothingSent();
    }
}
