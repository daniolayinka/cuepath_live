<?php

namespace Tests\Feature;

use App\Models\User;
use App\PlanCatalog;
use App\SquadPayments;
use App\WorkspaceAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StudioLiveBillingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['inertia.ssr.enabled' => false, 'billing.enforce' => true, 'billing.squad.environment' => 'sandbox', 'billing.squad.secret_key' => 'sandbox_sk_test']);
        Http::preventStrayRequests();
    }

    public function test_payment_plan_identifier_follows_the_owner_even_when_a_grant_controls_access(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addMonth(), 'complimentary_until' => now()->addWeek(), 'complimentary_plan_slug' => 'paid']);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $access = app(WorkspaceAccess::class);
        $this->assertSame('paid', $access->summary($owner)['payment_plan_slug']);
        $owner->forceFill(['billing_plan_slug' => 'event-team'])->save();
        foreach ([$owner, $member] as $user) {
            $summary = $access->summary($user);
            $this->assertSame('event-team', $summary['payment_plan_slug']);
            $this->assertSame('paid', $summary['plan_slug']);
        }
    }

    public function test_optional_camera_access_tracks_the_owner_period_and_can_be_removed(): void
    {
        $owner = User::factory()->create(['trial_ends_at' => now()->addMonthsNoOverflow(2)]);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $access = app(WorkspaceAccess::class);
        $this->assertFalse($access->allows($member, 'live_inputs'));
        $this->assertTrue($access->allows($member, 'transcribe'));
        $this->actingAs($member)->putJson('/billing/studio-live', ['enabled' => true])->assertForbidden();
        $this->actingAs($owner)->put('/billing/studio-live', ['enabled' => true])->assertRedirect(route('studio'));
        $this->assertTrue($access->allows($member, 'live_inputs'));
        $this->put('/billing/studio-live', ['enabled' => false])->assertRedirect('/billing');
        $this->assertFalse($access->allows($member, 'live_inputs'));
        $payload = $access->filterOutput($member, ['background' => ['kind' => 'live_input'], 'audio' => ['main_sent' => true, 'ducking' => true]]);
        $this->assertNull($payload['background']);
        $this->assertFalse($payload['audio']['ducking']);
        $this->assertTrue($payload['audio']['main_sent']);
        $this->put('/billing/studio-live', ['enabled' => true])->assertRedirect(route('studio'));
        $this->travelTo($owner->trial_ends_at);
        $this->assertFalse($access->allows($member, 'live_inputs'));
        $this->putJson('/billing/studio-live', ['enabled' => true])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_active_grant_includes_all_studio_features_until_expiry_and_preserves_plan_limits(): void
    {
        DB::table('billing_plans')->insert(['slug' => 'private-songs', 'name' => 'Choir', 'monthly_amount' => 100000, 'annual_amount' => 1000000,
            'storage_bytes' => 1000000, 'additional_members' => 0, 'features' => '["song"]', 'public' => false]);
        $owner = User::factory()->create(['complimentary_until' => now()->addWeek(), 'complimentary_plan_slug' => 'private-songs']);
        $summary = app(WorkspaceAccess::class)->summary($owner);
        $this->assertSame('Choir', $summary['plan_name']);
        $this->assertTrue($summary['features']['song']);
        $this->assertFalse($summary['studio_live']['can_manage']);
        $this->assertTrue($summary['features']['live_inputs']);
        $this->assertTrue($summary['features']['transcribe']);
        $this->assertSame(1000000, $summary['storage_limit_bytes']);
        $this->assertSame(0, $summary['additional_members']);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $access = app(WorkspaceAccess::class);
        $this->assertTrue($access->allows($member, 'live_inputs'));
        $member->is_active = false;
        $this->assertFalse($access->allows($member, 'live_inputs'));
        $this->actingAs($owner)->putJson('/billing/studio-live', ['enabled' => true])->assertForbidden();
        $this->postJson('/billing/checkout', ['plan_slug' => 'private-songs', 'interval' => 'annual'])->assertUnprocessable();
        $this->travelTo($owner->complimentary_until);
        $this->assertFalse($access->allows($owner, 'live_inputs'));
        $this->assertNull($owner->fresh()->studio_live_until);
        Http::assertNothingSent();
    }

    public function test_grant_expiry_resumes_the_saved_paid_live_and_trial_terms(): void
    {
        $grantEnd = now()->addWeek()->startOfSecond();
        $owner = User::factory()->create([
            'complimentary_until' => $grantEnd,
            'paid_until' => $grantEnd->copy()->addMonth(),
            'studio_live_until' => $grantEnd->copy()->addDay(),
            'trial_eligible' => true,
        ]);
        $access = app(WorkspaceAccess::class);
        $this->travelTo($grantEnd->copy()->subSecond());
        $this->assertTrue($access->summary($owner)['complimentary_active']);
        $this->assertFalse($access->summary($owner)['trial']['can_start']);
        $this->actingAs($owner)->post('/billing/trial')->assertConflict();
        $this->putJson('/billing/studio-live', ['enabled' => false])->assertForbidden();
        $this->travelTo($grantEnd);
        $summary = $access->summary($owner->fresh());
        $this->assertFalse($summary['complimentary_active']);
        $this->assertTrue($summary['features']['live_inputs']);
        $this->assertTrue($summary['trial']['can_start']);
        $this->travelTo($owner->studio_live_until);
        $this->assertFalse($access->allows($owner, 'live_inputs'));
        $this->assertTrue($access->paid($owner));
        $this->assertNull($owner->fresh()->trial_started_at);
    }

    public function test_stale_inertia_quote_returns_to_billing_with_current_prices_for_review(): void
    {
        $this->actingAs(User::factory()->create());
        $redirect = $this->post('/billing/checkout', ['interval' => 'annual', 'plan_version' => 123], ['X-Inertia' => 'true'])
            ->assertStatus(303)->assertRedirect(route('billing'))->assertSessionHasErrors('stale_quote');
        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $redirect->getCookie($sessionCookie)->getValue())->get('/billing')->assertOk()->assertInertia(fn ($page) => $page->component('Billing')
            ->has('errors.stale_quote')->where('planCatalog.0.version', 0)
            ->where('planCatalog.0.annual_amount', 5000000)->where('plan.prices.annual', 5000000)->etc());
        $this->assertDatabaseCount('billing_payments', 0);
        Http::assertNothingSent();
    }

    public function test_renewal_requires_consent_to_current_quote_and_confirms_against_stored_total(): void
    {
        $owner = User::factory()->create(['paid_until' => now()->addDay()]);
        $plan = app(PlanCatalog::class)->find();
        DB::table('billing_plans')->insert(['slug' => 'paid', 'name' => 'Studio', 'monthly_amount' => 500000, 'annual_amount' => 5000000,
            'storage_bytes' => 2000000000, 'additional_members' => 2, 'features' => json_encode($plan['features']),
            'live_terms' => json_encode(['monthly' => 123400, 'annual' => 900000, 'effective_at' => now()->addDay()->toIso8601String()])]);
        $this->actingAs($owner)->put('/billing/studio-live', ['enabled' => true])->assertRedirect(route('studio'));
        $this->travel(1)->day();
        $owner->forceFill(['paid_until' => now()->addWeek()])->save();
        $this->putJson('/billing/studio-live', ['enabled' => true])->assertUnprocessable();
        $this->postJson('/billing/checkout', ['interval' => 'monthly', 'studio_live' => true, 'studio_live_amount' => 0, 'plan_version' => 1])->assertConflict()->assertJsonPath('code', 'stale_quote');
        $this->postJson('/billing/checkout', ['interval' => 'monthly', 'studio_live' => false, 'plan_version' => 0])->assertConflict()->assertJsonPath('code', 'stale_quote');
        Http::assertNothingSent();
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => 'https://sandbox-pay.squadco.com/test']])]);
        $this->post('/billing/checkout', ['interval' => 'monthly'])->assertRedirect();
        $this->assertDatabaseHas('billing_payments', ['amount' => 500000]);
        $this->post('/billing/checkout', ['interval' => 'monthly', 'studio_live' => true, 'studio_live_amount' => 123400, 'plan_version' => 1])->assertRedirect();
        $order = DB::table('billing_payments')->where('amount', 623400)->sole();
        $this->assertSame(123400, json_decode($order->plan_snapshot, true)['order']['live_amount']);
        DB::table('billing_plans')->update(['live_terms' => null, 'version' => 2]);
        Http::fake(['*/transaction/verify/*' => Http::response(['success' => true, 'data' => [
            'transaction_status' => 'Success', 'transaction_amount' => 623400, 'transaction_ref' => $order->reference, 'email' => $owner->email,
            'transaction_currency_id' => 'NGN', 'gateway_transaction_ref' => 'gateway-test']])]);
        $this->assertTrue(app(SquadPayments::class)->confirm($order->reference));
        $this->assertTrue($owner->refresh()->paid_until->equalTo($owner->studio_live_until));
    }
}
