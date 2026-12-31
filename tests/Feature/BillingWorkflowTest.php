<?php

namespace Tests\Feature;

use App\Models\User;
use App\SquadPayments;
use App\WorkspaceAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BillingWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['inertia.ssr.enabled' => false, 'billing.enforce' => true, 'billing.bible_enabled' => false, 'billing.squad.secret_key' => 'sandbox_sk_test-secret', 'billing.squad.environment' => 'sandbox']);
        Http::preventStrayRequests();
    }

    public function test_billing_identifies_the_signed_in_user_and_the_shared_workspace(): void
    {
        $owner = User::factory()->create(['workspace_name' => 'Test workspace']);
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        foreach ([$owner, $member] as $user) {
            $this->actingAs($user)->get('/billing')->assertOk()->assertInertia(fn ($page) => $page
                ->where('account.name', $user->name)->where('account.email', $user->email)
                ->where('account.workspace', 'Test workspace')->where('account.role', $user->isOwner() ? 'Owner' : 'Member')->etc());
        }
    }

    private function order(User $user, string $interval = 'monthly', ?int $amount = null): string
    {
        $ref = 'CuePath'.str_replace('-', '', (string) Str::uuid());
        DB::table('billing_payments')->insert(['id' => (string) Str::uuid(), 'reference' => $ref, 'user_id' => $user->id, 'interval' => $interval, 'amount' => $amount ?? config('billing.prices.'.$interval), 'currency' => 'NGN', 'environment' => 'sandbox', 'email' => $user->email, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return $ref;
    }

    private function verified(User $user, string $reference, array $overrides = []): array
    {
        $payment = DB::table('billing_payments')->where('reference', $reference)->first();

        return ['success' => true, 'data' => [...['transaction_amount' => (int) $payment->amount, 'transaction_ref' => $reference, 'email' => $user->email, 'transaction_status' => 'Success', 'transaction_currency_id' => 'NGN', 'gateway_transaction_ref' => 'gateway-'.$reference], ...$overrides]];
    }

    private function webhook(string $reference, ?string $signature = null): TestResponse
    {
        $body = json_encode(['Event' => 'charge_successful', 'TransactionRef' => $reference, 'Body' => ['transaction_ref' => $reference]]);
        $signature ??= strtoupper(hash_hmac('sha512', $body, 'sandbox_sk_test-secret'));

        return $this->call('POST', '/webhooks/squad', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SQUAD_ENCRYPTED_BODY' => $signature], $body);
    }

    public function test_checkout_prices_and_identity_come_from_the_server(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => 'https://sandbox-pay.squadco.com/checkout']])]);
        foreach (['monthly' => 500000, 'annual' => 5000000] as $interval => $amount) {
            $this->post('/billing/checkout', ['interval' => $interval])->assertRedirect('https://sandbox-pay.squadco.com/checkout');
            $this->assertDatabaseHas('billing_payments', ['user_id' => $user->id, 'interval' => $interval, 'amount' => $amount, 'currency' => 'NGN', 'status' => 'pending']);
            Http::assertSent(fn ($request) => $request['amount'] === $amount && $request['email'] === $user->email && $request['currency'] === 'NGN' && $request['is_recurring'] === false && $request->hasHeader('Authorization', 'Bearer sandbox_sk_test-secret'));
        }
        $this->assertNull($user->fresh()->paid_until);
    }

    public function test_checkout_rejects_browser_price_currency_and_customer_overrides(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['amount' => 1, 'currency' => 'USD', 'user_id' => 999] as $field => $value) {
            $this->postJson('/billing/checkout', ['interval' => 'monthly', $field => $value])->assertUnprocessable();
        }
        $this->postJson('/billing/checkout', ['interval' => 'lifetime'])->assertUnprocessable();
        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_payments', 0);
    }

    public function test_verified_callback_and_replayed_webhook_grant_access_only_once(): void
    {
        $this->travelTo(now()->startOfDay());
        $user = User::factory()->create();
        $ref = $this->order($user);
        Http::fake(['*/transaction/verify/'.$ref => Http::response($this->verified($user, $ref))]);
        $this->actingAs($user)->get('/billing/return/'.$ref.'?status=success&amount=1')->assertRedirect('/billing');
        $until = $user->fresh()->paid_until;
        $this->assertTrue($until->equalTo(now()->addMonthNoOverflow()));
        $this->get('/billing/return/'.$ref)->assertRedirect('/billing');
        $this->webhook($ref)->assertOk();
        $this->assertTrue($until->equalTo($user->fresh()->paid_until));
        $this->assertDatabaseHas('billing_payments', ['reference' => $ref, 'status' => 'paid']);
        Http::assertSentCount(1);
    }

    public function test_early_annual_renewal_adds_a_year_and_uses_the_workspace_owner(): void
    {
        $this->travelTo(now()->startOfDay());
        $owner = User::factory()->create(['paid_until' => now()->addDays(10)]);
        $ref = $this->order($owner, 'annual');
        Http::fake(['*/transaction/verify/'.$ref => Http::response($this->verified($owner, $ref))]);
        $this->webhook($ref)->assertOk();
        $this->assertTrue($owner->fresh()->paid_until->equalTo(now()->addDays(10)->addYearNoOverflow()));
        $this->assertSame('annual', $owner->fresh()->billing_interval);
    }

    public function test_unsigned_webhooks_and_browser_success_flags_cannot_activate_a_plan(): void
    {
        $user = User::factory()->create();
        $ref = $this->order($user);
        $this->webhook($ref, str_repeat('0', 128))->assertUnauthorized();
        Http::assertNothingSent();
        Http::fake(['*/transaction/verify/'.$ref => Http::response($this->verified($user, $ref, ['transaction_status' => 'Pending']))]);
        $this->actingAs($user)->get('/billing/return/'.$ref.'?status=Success')->assertRedirect('/billing');
        $this->assertNull($user->fresh()->paid_until);
        $this->assertDatabaseHas('billing_payments', ['reference' => $ref, 'status' => 'pending']);
    }

    public function test_verified_amount_currency_reference_and_email_must_match_the_order(): void
    {
        $user = User::factory()->create();
        foreach (['transaction_amount' => 1, 'transaction_currency_id' => 'USD', 'transaction_ref' => 'other-reference', 'email' => 'other@example.test'] as $key => $value) {
            $ref = $this->order($user);
            Http::fake(['*/transaction/verify/'.$ref => Http::response($this->verified($user, $ref, [$key => $value]))]);
            $this->webhook($ref)->assertUnprocessable();
            $this->assertNull($user->fresh()->paid_until);
            $this->assertDatabaseHas('billing_payments', ['reference' => $ref, 'status' => 'pending']);
        }
    }

    public function test_customers_cannot_manage_other_workspaces_or_switch_provider_environment(): void
    {
        $owner = User::factory()->create();
        $ref = $this->order($owner);
        $this->actingAs(User::factory()->create())->get('/billing/return/'.$ref)->assertNotFound();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        $this->actingAs($member)->post('/billing/checkout', ['interval' => 'monthly'])->assertForbidden();
        $this->get('/billing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('payments', [])->where('plan.is_owner', false)->etc());
        config(['billing.squad.environment' => 'live']);
        $this->webhook($ref)->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_provider_failure_and_untrusted_checkout_urls_leave_the_customer_free(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Http::fake(['*/transaction/initiate' => Http::sequence()->push(['data' => ['checkout_url' => 'https://attacker.example/checkout']])->push([], 503)]);
        $this->post('/billing/checkout', ['interval' => 'monthly'])->assertSessionHasErrors('payment');
        $this->post('/billing/checkout', ['interval' => 'monthly'])->assertSessionHasErrors('payment');
        $this->assertNull($user->fresh()->paid_until);
        $this->assertSame(2, DB::table('billing_payments')->where('status', 'initiation_failed')->count());
    }

    public function test_pricing_is_public_without_exposing_payment_records(): void
    {
        $this->get('/pricing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Billing')->where('authenticated', false)->where('payments', [])->where('plan.prices.monthly', 500000)->etc());
        Http::assertNothingSent();
    }

    public function test_one_provider_transaction_cannot_pay_two_orders(): void
    {
        $user = User::factory()->create();
        $first = $this->order($user);
        $second = $this->order($user);
        Http::fake([
            '*/transaction/verify/'.$first => Http::response($this->verified($user, $first, ['gateway_transaction_ref' => 'same-gateway'])),
            '*/transaction/verify/'.$second => Http::response($this->verified($user, $second, ['gateway_transaction_ref' => 'same-gateway'])),
        ]);
        $this->webhook($first)->assertOk();
        $until = $user->fresh()->paid_until;
        $this->webhook($second)->assertUnprocessable();
        $this->assertTrue($until->equalTo($user->fresh()->paid_until));
        $this->assertDatabaseHas('billing_payments', ['reference' => $second, 'status' => 'pending']);
    }

    public function test_missing_squad_credentials_disable_checkout_without_network_calls(): void
    {
        config(['billing.squad.secret_key' => null]);
        $this->actingAs(User::factory()->create())->get('/billing')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Billing')->where('checkoutReady', false)->where('plan.prices.monthly', 500000)->where('plan.prices.annual', 5000000)->etc());
        $this->post('/billing/checkout', ['interval' => 'monthly'])->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_live_key_is_not_treated_as_ready_in_sandbox_mode(): void
    {
        config(['billing.squad.secret_key' => 'live_sk_example', 'billing.squad.environment' => 'sandbox']);
        $this->assertFalse(app(SquadPayments::class)->configured());
        $this->actingAs(User::factory()->create())->post('/billing/checkout', ['interval' => 'monthly'])->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_private_checkout_is_hidden_and_rejected_for_ordinary_customers(): void
    {
        $user = User::factory()->create();
        config(['billing.test_checkout.enabled' => true, 'billing.test_checkout.emails' => ['designated@example.test']]);
        $this->actingAs($user)->get('/billing')->assertInertia(fn (AssertableInertia $page) => $page->where('testCheckout', null)->where('plan.prices.monthly', 500000)->where('plan.prices.annual', 5000000)->etc());
        $this->postJson('/billing/checkout', ['interval' => 'test'])->assertUnprocessable();
        Http::assertNothingSent();
        $this->assertDatabaseMissing('billing_payments', ['user_id' => $user->id, 'interval' => 'test']);
    }

    public function test_private_1000_naira_payment_uses_normal_verification_and_webhooks_and_grants_one_day_once(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        config(['billing.test_checkout.enabled' => true, 'billing.test_checkout.emails' => [$user->email]]);
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => 'https://sandbox-pay.squadco.com/test-checkout']])]);
        $this->actingAs($user)->get('/billing')->assertInertia(fn (AssertableInertia $page) => $page->where('testCheckout.amount', 100000)->where('testCheckout.days', 1)->etc());
        $this->post('/billing/checkout', ['interval' => 'test'])->assertRedirect('https://sandbox-pay.squadco.com/test-checkout');
        $payment = DB::table('billing_payments')->where('user_id', $user->id)->sole();
        $this->assertSame(100000, (int) $payment->amount);
        $this->assertSame('test', $payment->interval);
        Http::assertSent(fn ($request) => $request['amount'] === 100000 && $request['is_recurring'] === false && $request['pass_charge'] === false);
        $this->assertNull($user->fresh()->paid_until);
        Http::fake(['*/transaction/verify/'.$payment->reference => Http::response($this->verified($user, $payment->reference))]);
        $this->get('/billing/return/'.$payment->reference)->assertRedirect('/billing');
        $until = now()->addDay()->toDateTimeString();
        $this->assertSame($until, $user->fresh()->paid_until->toDateTimeString());
        $this->assertTrue(app(WorkspaceAccess::class)->paid($user->fresh()));
        $this->webhook($payment->reference)->assertOk();
        $this->webhook($payment->reference)->assertOk();
        $this->assertSame($until, $user->fresh()->paid_until->toDateTimeString());
        $this->assertDatabaseHas('billing_payments', ['reference' => $payment->reference, 'status' => 'paid', 'access_until' => $until]);
        $this->travel(25)->hours();
        $this->assertFalse(app(WorkspaceAccess::class)->paid($user->fresh()));
    }

    public function test_allowlisted_owner_can_use_their_one_time_price_once_and_resume_the_pending_checkout(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $member = User::factory()->create(['account_owner_id' => $owner->id]);
        config(['billing.test_checkout.enabled' => true, 'billing.test_checkout.emails' => [$owner->email, $other->email, $member->email],
            'billing.test_checkout.one_time_amounts' => [Str::lower($owner->email) => 10000, Str::lower($member->email) => 10000]]);
        $checkout = 'https://sandbox-pay.squadco.com/private-test';
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => $checkout]])]);
        $this->actingAs($member)->postJson('/billing/checkout', ['interval' => 'test'])->assertForbidden();
        $this->actingAs($other)->get('/billing')->assertInertia(fn (AssertableInertia $page) => $page->where('testCheckout.amount', 100000)->etc());
        $this->actingAs($owner)->get('/billing')->assertInertia(fn (AssertableInertia $page) => $page->where('testCheckout.amount', 10000)->etc());
        $this->post('/billing/checkout', ['interval' => 'test'])->assertRedirect($checkout);
        $this->post('/billing/checkout', ['interval' => 'test'])->assertRedirect($checkout);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['amount'] === 10000 && $request['is_recurring'] === false);
        $payment = DB::table('billing_payments')->where('user_id', $owner->id)->sole();
        Http::fake(['*/transaction/verify/'.$payment->reference => Http::response($this->verified($owner, $payment->reference, ['transaction_status' => 'success']))]);
        $this->get('/billing/return/'.$payment->reference)->assertRedirect('/billing');
        $this->get('/billing')->assertInertia(fn (AssertableInertia $page) => $page->where('testCheckout', null)->etc());
        $this->postJson('/billing/checkout', ['interval' => 'test'])->assertUnprocessable();
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
        $this->assertDatabaseHas('billing_payments', ['id' => $payment->id, 'amount' => 10000, 'status' => 'paid']);
    }

    public function test_override_is_still_private_and_an_inflight_initiation_cannot_create_another_checkout(): void
    {
        $owner = User::factory()->create();
        config(['billing.test_checkout.enabled' => true, 'billing.test_checkout.one_time_amounts' => [Str::lower($owner->email) => 10000]]);
        $this->actingAs($owner)->postJson('/billing/checkout', ['interval' => 'test'])->assertUnprocessable();
        config(['billing.test_checkout.emails' => [$owner->email]]);
        $this->order($owner, 'test', 10000);
        $this->postJson('/billing/checkout', ['interval' => 'test'])->assertUnprocessable()->assertJsonValidationErrors('payment');
        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_payments', 1);
    }

    public function test_previously_initiated_private_payment_verifies_at_its_recorded_price(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $ref = $this->order($user, 'test', 50000);
        Http::fake(['*/transaction/verify/'.$ref => Http::response($this->verified($user, $ref))]);
        $this->actingAs($user)->get('/billing/return/'.$ref)->assertRedirect('/billing');
        $this->assertDatabaseHas('billing_payments', ['reference' => $ref, 'amount' => 50000, 'status' => 'paid', 'access_until' => now()->addDay()->toDateTimeString()]);
    }

    public function test_private_checkout_switch_must_be_enabled_even_for_an_allowlisted_owner(): void
    {
        $user = User::factory()->create();
        config(['billing.test_checkout.enabled' => false, 'billing.test_checkout.emails' => [$user->email]]);
        $this->actingAs($user)->postJson('/billing/checkout', ['interval' => 'test'])->assertUnprocessable();
        $this->get('/billing')->assertInertia(fn (AssertableInertia $page) => $page->where('testCheckout', null)->etc());
        Http::assertNothingSent();
    }
}
