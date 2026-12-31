<?php

namespace Tests\Feature;

use App\Models\User;
use App\PlanCatalog;
use App\SquadAutoRenewals;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SquadAutoRenewalsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['billing.squad.secret_key' => 'sandbox_sk_example', 'billing.squad.environment' => 'sandbox']);
        Http::preventStrayRequests();
    }

    private function webhook(array $body, bool $signed = true): TestResponse
    {
        $json = json_encode(['Event' => 'charge_successful', 'TransactionRef' => $body['transaction_ref'], 'Body' => $body], JSON_THROW_ON_ERROR);
        $signature = $signed ? strtoupper(hash_hmac('sha512', $json, 'sandbox_sk_example')) : 'invalid';

        return $this->call('POST', '/webhooks/squad', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SQUAD_ENCRYPTED_BODY' => $signature], $json);
    }

    public function test_paid_enrollment_requires_authenticated_card_details_and_can_be_cancelled_without_losing_access(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $verify = null;
        Http::fake(function ($request) use (&$verify) {
            return match (true) {
                str_ends_with($request->url(), '/transaction/initiate') => Http::response(['data' => ['checkout_url' => 'https://sandbox-pay.squadco.com/start']]),
                str_contains($request->url(), '/transaction/verify/') => Http::response(['success' => true, 'data' => $verify]),
                str_ends_with($request->url(), '/cancel/recurring') => Http::response(['success' => true]),
                default => throw new \RuntimeException('Unexpected provider call'),
            };
        });

        $consent = ['interval' => 'annual', 'auto_renew' => true, 'auto_renew_amount' => 5000000, 'plan_version' => app(PlanCatalog::class)->find()['version']];
        $this->post('/billing/checkout', $consent)->assertRedirect('https://sandbox-pay.squadco.com/start');
        $this->post('/billing/checkout', $consent)->assertSessionHasErrors('auto_renew');
        Http::assertSent(fn ($r) => $r['is_recurring'] === true && $r['amount'] === 5000000);
        $reference = DB::table('billing_auto_renewals')->where('user_id', $owner->id)->value('enrollment_reference');
        $verify = ['transaction_ref' => $reference, 'transaction_amount' => 5000000, 'transaction_status' => 'Success', 'transaction_currency_id' => 'NGN', 'email' => $owner->email, 'gateway_transaction_ref' => 'gateway-1'];
        $body = ['transaction_ref' => $reference, 'amount' => 5000000, 'currency' => 'NGN', 'email' => $owner->email, 'gateway_ref' => 'gateway-1', 'payment_information' => ['payment_type' => 'Card', 'token_id' => 'test-token']];
        $this->get('/billing/return/'.$reference)->assertRedirect('/billing');
        $this->assertDatabaseHas('billing_auto_renewals', ['status' => 'pending', 'token' => null]);
        $this->webhook($body, false)->assertUnauthorized();
        $this->webhook([...$body, 'amount' => 1])->assertUnprocessable();
        $this->webhook($body)->assertOk();
        $active = DB::table('billing_auto_renewals')->first();
        $this->assertSame('active', $active->status);
        $this->assertNotSame('test-token', $active->token);
        $this->assertSame('test-token', Crypt::decryptString($active->token));
        $this->assertSame($owner->fresh()->paid_until->toDateTimeString(), $active->next_charge_at);
        $this->assertArrayNotHasKey('token', app(SquadAutoRenewals::class)->details($owner));
        $this->delete('/billing/auto-renewal')->assertRedirect('/billing');
        Http::assertSent(fn ($r) => $r->method() === 'PATCH' && $r['auth_code'] === ['test-token']);
        $this->webhook($body)->assertOk();
        $this->assertDatabaseHas('billing_auto_renewals', ['status' => 'cancelled', 'next_charge_at' => null, 'token' => null]);
        $this->assertSame($active->next_charge_at, $owner->fresh()->paid_until->toDateTimeString());
    }

    public function test_provider_cancellation_failure_stops_charges_and_owner_can_retry(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $renewals = app(SquadAutoRenewals::class);
        DB::transaction(fn () => $renewals->reserve($owner, 'test-reference', app(PlanCatalog::class)->find(), 'monthly', 500000));
        DB::table('billing_auto_renewals')->update(['status' => 'active', 'token' => Crypt::encryptString('test-token'), 'next_charge_at' => now()]);
        Http::fake(['*/cancel/recurring' => Http::sequence()->push([], 503)->push(['success' => true])]);
        $this->delete('/billing/auto-renewal')->assertSessionHasErrors('auto_renew');
        $this->assertDatabaseHas('billing_auto_renewals', ['status' => 'cancellation_pending', 'next_charge_at' => null]);
        $this->delete('/billing/auto-renewal')->assertRedirect('/billing');
        $this->assertDatabaseHas('billing_auto_renewals', ['status' => 'cancelled', 'token' => null]);
        $this->delete('/billing/auto-renewal')->assertRedirect('/billing');
        Http::assertSentCount(2);
    }

    public function test_stale_checkout_cannot_enroll_an_owner_after_a_complimentary_grant_starts(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        User::whereKey($owner->id)->update(['complimentary_until' => now()->addMonth()]);
        $this->assertNull($owner->complimentary_until);
        $consent = ['interval' => 'monthly', 'auto_renew' => true, 'auto_renew_amount' => 500000, 'plan_version' => app(PlanCatalog::class)->find()['version']];
        $this->postJson('/billing/checkout', $consent)->assertUnprocessable()->assertJsonValidationErrors('auto_renew');
        $this->assertDatabaseCount('billing_auto_renewals', 0);
        $this->assertDatabaseCount('billing_payments', 0);
        Http::assertNothingSent();

        $this->freezeTime();
        User::whereKey($owner->id)->update(['complimentary_until' => now(), 'trial_ends_at' => now()->addDay()]);
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => 'https://sandbox-pay.squadco.com/checkout']])]);
        $this->post('/billing/checkout', $consent)->assertRedirect('https://sandbox-pay.squadco.com/checkout');
        $this->assertDatabaseHas('billing_auto_renewals', ['user_id' => $owner->id, 'status' => 'pending']);
    }

    public function test_stale_amount_test_checkout_and_member_cannot_authorize_charges(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        config(['billing.test_checkout.enabled' => true, 'billing.test_checkout.emails' => [$owner->email]]);
        $consent = ['interval' => 'monthly', 'auto_renew' => true, 'auto_renew_amount' => 1, 'plan_version' => app(PlanCatalog::class)->find()['version']];
        $this->postJson('/billing/checkout', $consent)->assertConflict();
        $this->postJson('/billing/checkout', [...$consent, 'interval' => 'test'])->assertUnprocessable();
        $this->actingAs(User::factory()->create(['account_owner_id' => $owner->id]));
        $this->postJson('/billing/checkout', $consent)->assertForbidden();
        $this->delete('/billing/auto-renewal')->assertForbidden();
        Http::assertNothingSent();
        $this->assertDatabaseCount('billing_auto_renewals', 0);
    }
}
