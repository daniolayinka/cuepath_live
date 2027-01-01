<?php

namespace Tests\Feature;

use App\Models\User;
use App\SquadPayments;
use App\StaffAccess;
use App\WorkspaceAccess;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class PlatformManagementTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->staff($this->admin);
        config(['inertia.ssr.enabled' => false]);
        Http::preventStrayRequests();
    }

    public function test_plan_creation_prices_checkout_and_feature_limits_use_the_server_catalogue(): void
    {
        $this->post('/admin/plans', $this->planData())->assertRedirect();
        $this->assertDatabaseHas('billing_plans', ['slug' => 'events', 'monthly_amount' => 1500050, 'annual_amount' => 15000010, 'storage_bytes' => 5000000000]);
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'plan.saved', 'actor_id' => $this->admin->id]);
        $owner = User::factory()->create();
        $this->actingAs($owner)->get('/billing')->assertInertia(fn (Page $page) => $page->has('planCatalog', 2));
        config(['billing.enforce' => true, 'billing.squad.environment' => 'sandbox', 'billing.squad.secret_key' => 'sandbox_sk_test']);
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => 'https://sandbox-pay.squadco.com/test']])]);
        $this->post('/billing/checkout', ['interval' => 'monthly', 'plan_slug' => 'events'])->assertRedirect('https://sandbox-pay.squadco.com/test');
        $payment = DB::table('billing_payments')->first();
        $this->assertSame(1500050, (int) $payment->amount);
        $this->assertSame('events', $payment->plan_slug);
        $this->staff($this->admin)->put('/admin/plans/events', [...$this->planData(), 'version' => 1, 'monthly_naira' => '20000.00'])->assertRedirect();
        $this->assertSame(1500050, (int) DB::table('billing_payments')->first()->amount);
        Http::fake(['*/transaction/verify/*' => Http::response(['success' => true, 'data' => ['transaction_amount' => 1500050, 'transaction_ref' => $payment->reference,
            'email' => $owner->email, 'transaction_status' => 'Success', 'transaction_currency_id' => 'NGN', 'gateway_transaction_ref' => 'gateway-'.Str::random(15)]])]);
        $this->assertTrue(app(SquadPayments::class)->confirm($payment->reference));
        $owner->refresh();
        $this->assertSame('events', $owner->billing_plan_slug);
        $access = app(WorkspaceAccess::class);
        $this->assertSame(5000000000, $access->storageLimit($owner));
        $this->assertTrue($access->allows($owner, 'file'));
        $this->assertFalse($access->allows($owner, 'video'));
    }

    public function test_retired_and_private_plans_block_new_checkout_and_keep_existing_access(): void
    {
        $this->post('/admin/plans', [...$this->planData(), 'active' => false])->assertRedirect();
        $owner = User::factory()->create(['paid_until' => now()->addMonth(), 'billing_plan_slug' => 'events']);
        config(['billing.enforce' => true, 'billing.squad.environment' => 'sandbox', 'billing.squad.secret_key' => 'sandbox_sk_test']);
        $this->assertTrue(app(WorkspaceAccess::class)->allows($owner, 'file'));
        $this->actingAs($owner)->post('/billing/checkout', ['interval' => 'monthly', 'plan_slug' => 'events'])->assertUnprocessable();
        $this->staff($this->admin)->put('/admin/plans/events', [...$this->planData(), 'version' => 1, 'public' => false])->assertRedirect();
        $this->actingAs($owner)->post('/billing/checkout', ['interval' => 'monthly', 'plan_slug' => 'events'])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_unauthorized_roles_cannot_manage_plans_roles_or_grants(): void
    {
        $target = User::factory()->create();
        foreach (['support', 'editorial_executive', 'editorial_manager'] as $role) {
            $this->staff(User::factory()->create(['staff_role' => $role]));
            $this->get('/admin/plans')->assertForbidden();
            $this->post('/admin/plans', $this->planData())->assertForbidden();
            $this->post('/admin/accounts/'.$target->id.'/action', $this->action('role', ['role' => 'administrator']))->assertForbidden();
            $this->post('/admin/accounts/'.$target->id.'/action', $this->action('grant_access', ['plan_slug' => 'paid', 'expires_at' => now()->addMonth()->format('Y-m-d\TH:i')]))->assertForbidden();
            $this->get('/admin/marketing')->assertForbidden();
        }
    }

    public function test_super_authority_requires_the_bound_identity_and_lower_roles_cannot_change_it(): void
    {
        Notification::fake();
        $principal = User::factory()->create(['email' => 'teaminventivo22@gmail.com', 'staff_role' => 'administrator']);
        $this->assertFalse(StaffAccess::isSuper($principal));
        DB::table('super_admin_principal')->insert(['id' => 1, 'user_id' => $principal->id]);
        $this->assertTrue(StaffAccess::isSuper($principal));
        $customer = User::factory()->create(['complimentary_until' => now()->addMonth()]);
        foreach (['revoke_access', 'grant_access'] as $action) {
            $this->postJson('/admin/accounts/'.$customer->id.'/action', $this->action($action, ['plan_slug' => 'paid', 'expires_at' => now()->addYear()->format('Y-m-d\TH:i')]))->assertForbidden();
        }
        foreach (['administrator', 'support'] as $role) {
            $this->staff(User::factory()->create(['staff_role' => $role]));
            $this->postJson('/admin/accounts/'.$principal->id.'/action', $this->action('revoke_sessions'))->assertForbidden();
            $this->postJson('/admin/accounts/'.$principal->id.'/recovery', ['reason' => 'Recovery case'])->assertForbidden();
        }
        Notification::assertNothingSent();
        $this->artisan('admin:staff', ['email' => $principal->email, 'role' => 'revoke', '--reason' => 'Attempted reassignment'])->assertFailed();
        $principal->forceFill(['email' => 'changed@example.test'])->save();
        $replacement = User::factory()->create(['email' => 'teaminventivo22@gmail.com', 'staff_role' => 'administrator']);
        $this->assertFalse(StaffAccess::isSuper($replacement));
        $this->assertFalse(StaffAccess::isSuper($principal));
    }

    public function test_customer_email_disclosure_is_single_account_case_linked_and_audited(): void
    {
        $customer = User::factory()->create(['name' => 'example@example.test', 'email' => 'example@example.test']);
        $support = User::factory()->create(['staff_role' => 'support']);
        $this->staff($support)->get('/admin/accounts/'.$customer->id)->assertOk()->assertDontSee($customer->email);
        $url = '/admin/accounts/'.$customer->id.'/email-reveal';
        $this->postJson($url)->assertJsonValidationErrors('case_reference');
        $response = $this->postJson($url, ['case_reference' => 'SUP-123'])->assertOk()->assertExactJson(['email' => $customer->email]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'account.email.reveal', 'actor_id' => $support->id, 'target_user_id' => $customer->id, 'details->case_reference' => 'SUP-123']);
        $this->get('/admin/accounts/'.$customer->id)->assertDontSee($customer->email);
        $this->staff(User::factory()->create(['staff_role' => 'marketing_manager']))->postJson($url, ['case_reference' => 'CASE-999'])->assertForbidden();
    }

    public function test_role_promotion_revocation_and_self_protection_are_audited(): void
    {
        $target = User::factory()->create();
        $this->post('/admin/accounts/'.$target->id.'/action', $this->action('role', ['role' => 'editorial_executive']))->assertRedirect();
        $this->assertSame('editorial_executive', $target->fresh()->staff_role);
        $this->assertSame(1, $target->fresh()->staff_access_version);
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'account.role', 'target_user_id' => $target->id]);
        $this->postJson('/admin/accounts/'.$this->admin->id.'/action', $this->action('role', ['role' => 'customer']))->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/admin/accounts/'.$target->id.'/action', $this->action('role', ['role' => 'customer']))->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->post('/admin/accounts/'.$target->id.'/action', $this->action('role', ['role' => 'customer', 'version' => 1]))->assertRedirect();
        $this->assertNull($target->fresh()->staff_role);
        $unverified = User::factory()->unverified()->create();
        $this->postJson('/admin/accounts/'.$unverified->id.'/action', $this->action('role', ['role' => 'support']))->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_suspending_an_owner_blocks_members_revokes_sessions_pairings_and_live_payload(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        DB::table('companion_pairings')->insert(['id' => Str::uuid()->toString(), 'target_user_id' => $member->id, 'claimed_by' => $owner->id, 'code_hash' => Str::random(64), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/admin/accounts/'.$owner->id.'/action', $this->action('suspend'))->assertRedirect();
        $this->assertFalse($owner->fresh()->is_active);
        $this->assertSame(1, $member->fresh()->session_version);
        $this->assertNotNull(DB::table('companion_pairings')->first()->revoked_at);
        $payload = app(WorkspaceAccess::class)->filterOutput($member->fresh(), ['snapshot' => ['secret' => true], 'ticker' => [], 'background' => [], 'prepared_media' => []]);
        $this->assertNull($payload['snapshot']);
        $this->assertSame('disabled', $payload['entitlement']);
        $this->actingAs($member->fresh())->get('/billing')->assertForbidden();
        $this->staff($this->admin)->post('/admin/accounts/'.$owner->id.'/action', $this->action('reactivate', ['version' => 1]))->assertRedirect();
        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_complimentary_access_does_not_create_receipts_or_revoke_paid_access(): void
    {
        config(['billing.enforce' => true]);
        $this->admin->update(['email' => 'teaminventivo22@gmail.com']);
        DB::table('super_admin_principal')->insert(['id' => 1, 'user_id' => $this->admin->id]);
        $owner = User::factory()->create(['paid_until' => now()->addDays(10)]);
        $paidUntil = $owner->paid_until->toDateTimeString();
        $this->post('/admin/accounts/'.$owner->id.'/action', $this->action('grant_access', ['plan_slug' => 'paid', 'expires_at' => now()->addMonth()->timezone('Africa/Lagos')->format('Y-m-d\TH:i')]))->assertRedirect();
        $this->assertSame($paidUntil, $owner->fresh()->paid_until->toDateTimeString());
        $this->assertTrue($owner->fresh()->complimentary_until->isFuture());
        $this->assertDatabaseCount('billing_payments', 0);
        $this->post('/admin/accounts/'.$owner->id.'/action', $this->action('revoke_access', ['version' => 1]))->assertRedirect();
        $this->assertNull($owner->fresh()->complimentary_until);
        $this->assertTrue(app(WorkspaceAccess::class)->paid($owner->fresh()));
        $this->assertSame($paidUntil, $owner->fresh()->paid_until->toDateTimeString());
    }

    public function test_support_can_revoke_customer_sessions_and_send_normal_recovery_but_not_access_staff(): void
    {
        Notification::fake();
        $support = User::factory()->create(['staff_role' => 'support']);
        $target = User::factory()->create();
        $this->staff($support)->post('/admin/accounts/'.$target->id.'/action', $this->action('revoke_sessions'))->assertRedirect();
        $this->assertSame(1, $target->fresh()->session_version);
        $this->post('/admin/accounts/'.$target->id.'/recovery', ['reason' => 'Customer requested recovery'])->assertRedirect();
        Notification::assertSentTo($target, ResetPassword::class);
        $this->post('/admin/accounts/'.$this->admin->id.'/recovery', ['reason' => 'Not authorized for staff'])->assertForbidden();
        $this->get('/admin/operations')->assertOk();
    }

    public function test_operations_never_returns_queue_payloads_or_raw_exceptions(): void
    {
        DB::table('failed_jobs')->insert(['uuid' => Str::uuid()->toString(), 'connection' => 'database', 'queue' => 'default', 'payload' => 'private-output-token', 'exception' => 'provider-secret-key', 'failed_at' => now()]);
        $this->get('/admin/operations')->assertOk()->assertDontSee('private-output-token')->assertDontSee('provider-secret-key')->assertInertia(fn (Page $page) => $page->missing('failedJobs.data.0.payload')->missing('failedJobs.data.0.exception'));
    }

    public function test_staff_login_defaults_to_admin_and_old_customer_sessions_are_invalidated(): void
    {
        $this->post('/logout');
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $customer = User::factory()->create();
        $this->staff($this->admin)->post('/admin/accounts/'.$customer->id.'/action', $this->action('revoke_sessions'))->assertRedirect();
        $this->actingAs($customer->fresh())->withSession(['auth_version' => 0])->get('/billing')->assertRedirect('/login')->assertSessionHas('status');
        $this->assertGuest();
        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect('/billing');
        $this->get('/billing')->assertOk();
    }

    public function test_management_overviews_expose_safe_paginated_data(): void
    {
        $customer = User::factory()->create(['name' => 'Campaign Browser Customer', 'email' => 'campaign-customer@example.test', 'marketing_opt_in' => true, 'created_at' => now()->subDays(60)]);
        User::factory()->create(['name' => 'Renewal Browser Customer', 'email' => 'renewal-customer@example.test', 'paid_until' => now()->subDays(15), 'marketing_opt_in' => true, 'customer_tags' => ['education'], 'created_at' => now()->subDays(60)]);
        User::factory()->create(['name' => 'Browser Team Member', 'account_owner_id' => $customer->id]);
        $this->get('/admin/accounts')->assertOk()->assertInertia(fn (Page $page) => $page->has('records.data', 4)->missing('records.data.0.password'));
        $this->get('/admin/plans')->assertOk()->assertInertia(fn (Page $page) => $page->where('plans.0.slug', 'paid'));
        $this->get('/admin/marketing')->assertOk()->assertInertia(fn (Page $page) => $page->where('customers.total', 2)->where('stageCounts.expired', 1));
        $this->get('/admin/operations')->assertOk();
        $this->get('/admin/campaigns')->assertOk();
    }

    /** @return array<string, mixed> */
    private function planData(): array
    {
        return ['slug' => 'events', 'name' => 'Event team', 'monthly_naira' => '15000.50', 'annual_naira' => '150000.10', 'storage_gb' => '5',
            'additional_members' => 5, 'features' => ['song', 'file'], 'active' => true, 'public' => true, 'version' => 0, 'reason' => 'Introduce the event team plan'];
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private function action(string $action, array $extra = []): array
    {
        return ['action' => $action, 'version' => 0, 'reason' => 'Approved support action', ...$extra];
    }

    private function staff(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version' => (int) $user->session_version, 'admin_verification' => ['user_id' => $user->id, 'version' => $user->staff_access_version, 'verified_at' => now()->timestamp]]);
    }
}
