<?php

namespace Tests\Feature;

use App\Models\User;
use App\PlanCatalog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduledRenewalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['app.key' => str_repeat('x', 32), 'billing.squad.environment' => 'sandbox', 'billing.squad.secret_key' => 'sandbox_sk_fixture']);
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfDay());
    }

    private function enroll(string $interval = 'monthly', array $attributes = []): User
    {
        $owner = User::factory()->create([...$attributes, 'billing_interval' => $interval]);
        $plan = app(PlanCatalog::class)->find('paid');
        $amount = $plan[$interval === 'annual' ? 'annual_amount' : 'monthly_amount'];
        $plan['order'] = ['studio_live' => false, 'base_amount' => $amount, 'live_amount' => 0, 'live_revision' => 0];
        $terms = ['user_id' => $owner->id, 'interval' => $interval, 'environment' => 'sandbox', 'amount' => $amount, 'currency' => 'NGN',
            'plan_slug' => 'paid', 'plan_snapshot' => json_encode($plan, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()];
        $reference = 'enrollment-'.Str::uuid();
        DB::table('billing_payments')->insert([...$terms, 'reference' => $reference, 'id' => (string) Str::uuid(),
            'email' => $owner->email, 'paid_at' => now()->subMonths(2), 'status' => 'paid']);
        DB::table('billing_auto_renewals')->insert([...$terms, 'enrollment_reference' => $reference, 'status' => 'active',
            'next_charge_at' => now(), 'token' => Crypt::encryptString('test-fixture-token')]);

        return $owner;
    }

    private function verify(Request $request, User $owner, int $amount): array
    {
        $ref = basename($request->url());

        return ['success' => true, 'data' => ['transaction_ref' => $ref, 'transaction_amount' => $amount, 'transaction_currency_id' => 'NGN',
            'transaction_status' => 'Success', 'gateway_transaction_ref' => 'fixture-'.$ref, 'email' => $owner->email]];
    }

    public static function intervals(): array
    {
        return [['monthly', 500000], ['annual', 5000000]];
    }

    #[DataProvider('intervals')]
    public function test_each_due_period_is_charged_and_granted_once(string $interval, int $amount): void
    {
        $owner = $this->enroll($interval);
        Http::fake(['*/transaction/charge_card' => Http::response(['success' => true]),
            '*/transaction/verify/*' => fn (Request $r) => Http::response($this->verify($r, $owner, $amount))]);
        $this->artisan('billing:renew-due')->assertSuccessful();
        $this->artisan('billing:renew-due')->assertSuccessful();
        $until = $interval === 'annual' ? now()->addYearNoOverflow() : now()->addMonthNoOverflow();
        $this->assertTrue($owner->fresh()->paid_until->equalTo($until));
        $this->assertDatabaseHas('billing_auto_renewals', ['user_id' => $owner->id, 'next_charge_at' => $until]);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['amount'] === $amount && $r['token_id'] === 'test-fixture-token'
            && $r->hasHeader('Authorization', 'Bearer sandbox_sk_fixture') && DB::table('billing_payments')->where('reference', $r['transaction_ref'])->where('status', 'paid')->exists());
    }

    public function test_ambiguous_charge_is_verified_again_without_submitting_another_debit(): void
    {
        $owner = $this->enroll();
        $verified = false;
        Http::fake(['*/transaction/charge_card' => Http::response([], 504), '*/transaction/verify/*' => function (Request $request) use ($owner, &$verified) {
            return $verified ? Http::response($this->verify($request, $owner, 500000)) : Http::response([], 503);
        }]);
        $this->artisan('billing:renew-due')->assertFailed();
        $this->assertNull($owner->fresh()->paid_until);
        DB::table('billing_auto_renewals')->where('user_id', $owner->id)->update(['status' => 'cancelled', 'next_charge_at' => null]);
        $verified = true;
        $this->artisan('billing:renew-due')->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertTrue($owner->fresh()->paid_until->equalTo(now()->addMonthNoOverflow()));
        $this->assertDatabaseHas('billing_auto_renewals', ['user_id' => $owner->id, 'status' => 'cancelled', 'next_charge_at' => null]);
        $this->assertSame(1, Http::recorded(fn (Request $r) => $r->method() === 'POST')->count());
    }

    public function test_mismatched_provider_amount_never_grants_access_or_causes_a_second_debit(): void
    {
        $owner = $this->enroll();
        Http::fake(['*/transaction/charge_card' => Http::response(['success' => true]),
            '*/transaction/verify/*' => fn (Request $request) => Http::response($this->verify($request, $owner, 1))]);
        $this->artisan('billing:renew-due')->assertFailed();
        $this->travel(25)->hours();
        $this->artisan('billing:renew-due')->assertFailed();
        $this->artisan('billing:renew-due')->assertSuccessful();
        $this->assertNull($owner->fresh()->paid_until);
        $this->assertDatabaseHas('billing_auto_renewals', ['user_id' => $owner->id, 'status' => 'review_required']);
        $this->assertDatabaseHas('billing_payments', ['user_id' => $owner->id, 'status' => 'needs_review', 'paid_at' => null]);
        $this->assertSame(1, Http::recorded(fn (Request $r) => $r->method() === 'POST')->count());
    }

    public function test_debits_require_active_enrollment_owner_and_unchanged_terms_and_wait_for_existing_access(): void
    {
        Http::fake();
        $cancelled = $this->enroll();
        DB::table('billing_auto_renewals')->where('user_id', $cancelled->id)->update(['status' => 'cancelled']);
        $disabled = $this->enroll(attributes: ['is_active' => false]);
        $member = $this->enroll(attributes: ['account_owner_id' => $cancelled->id]);
        $changedPrice = $this->enroll();
        DB::table('billing_auto_renewals')->where('user_id', $changedPrice->id)->increment('amount');
        $end = now()->addWeek();
        $grant = $this->enroll(attributes: ['complimentary_until' => $end]);
        $trial = $this->enroll(attributes: ['trial_started_at' => now(), 'trial_ends_at' => $end]);
        $manual = $this->enroll(attributes: ['paid_until' => $end]);
        User::factory()->create();
        $this->artisan('billing:renew-due')->assertSuccessful();
        Http::assertNothingSent();
        foreach ([$disabled, $member, $changedPrice] as $user) {
            $this->assertDatabaseHas('billing_auto_renewals', ['user_id' => $user->id, 'status' => 'review_required']);
        }
        foreach ([$grant, $trial, $manual] as $user) {
            $this->assertDatabaseHas('billing_auto_renewals', ['user_id' => $user->id, 'next_charge_at' => $end]);
        }
    }
}
