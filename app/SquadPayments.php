<?php

namespace App;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

class SquadPayments
{
    private const TEST_CHECKOUT_AMOUNT_KOBO = 100_000;

    public function configured(): bool
    {
        $environment = config('billing.squad.environment');
        $key = config('billing.squad.secret_key');
        if (! in_array($environment, ['sandbox', 'live'], true) || ! is_string($key) || trim($key) === '') {
            return false;
        }

        return $environment === 'sandbox' ? str_starts_with($key, 'sandbox_sk_') : ! str_starts_with($key, 'sandbox_');
    }

    public function testCheckoutAvailable(User $user): bool
    {
        if (! config('billing.test_checkout.enabled') || ! $user->isOwner()
            || ! in_array(Str::lower($user->email), array_map(fn ($email) => Str::lower($email), config('billing.test_checkout.emails', [])), true)) {
            return false;
        }

        $override = $this->oneTimeTestAmount($user);

        return $override === null || ! $this->testPayments($user, $override)->whereNotNull('paid_at')->exists();
    }

    private function oneTimeTestAmount(User $user): ?int
    {
        $amount = config('billing.test_checkout.one_time_amounts', [])[Str::lower($user->email)] ?? null;
        abort_if($amount !== null && (! is_int($amount) || $amount < 1), 503, 'The private checkout price is unavailable.');

        return $amount;
    }

    private function testPayments(User $user, int $amount): Builder
    {
        return DB::table('billing_payments')->where('user_id', $user->id)->where('interval', 'test')
            ->where('amount', $amount)->where('currency', config('billing.currency'))->where('environment', config('billing.squad.environment'));
    }

    public function testCheckoutDetails(User $user): ?array
    {
        return $this->testCheckoutAvailable($user) ? ['amount' => $this->oneTimeTestAmount($user) ?? self::TEST_CHECKOUT_AMOUNT_KOBO, 'days' => 1] : null;
    }

    public function endpoint(): string
    {
        return config('billing.squad.environment') === 'live' ? 'https://api-d.squadco.com' : 'https://sandbox-api-d.squadco.com';
    }

    public function initiate(User $user, string $interval, string $planSlug = 'paid', bool $live = false, ?int $quotedLive = null, ?int $version = null, bool $autoRenew = false, ?int $quotedTotal = null): string
    {
        abort_unless($this->configured(), 503, 'Payments are not available yet. Please try again later.');
        abort_unless(in_array($interval, ['monthly', 'annual', 'test'], true), 422);
        if ($autoRenew) {
            abort_unless($user->isOwner() && $user->is_active && $interval !== 'test', 422);
        }
        if ($interval === 'test') {
            abort_unless($this->testCheckoutAvailable($user), 403, 'This checkout is restricted to the payment test account.');
        }
        $plan = app(PlanCatalog::class)->find($planSlug);
        abort_unless($plan['active'] && ($plan['public'] || $interval === 'test'), 422, 'This plan is not open for checkout.');
        abort_if($interval !== 'test' && $user->paid_until?->isFuture() && ($user->billing_plan_slug ?: 'paid') !== $planSlug, 422, 'You can switch plans after your current paid period ends. Renew your existing plan to extend it.');
        $oneTimeAmount = $interval === 'test' ? $this->oneTimeTestAmount($user) : null;
        $amount = $interval === 'test' ? ($oneTimeAmount ?? self::TEST_CHECKOUT_AMOUNT_KOBO) : $plan[$interval === 'annual' ? 'annual_amount' : 'monthly_amount'];
        abort_unless(is_int($amount) && $amount > 0, 422);
        if ($interval !== 'test' && $version !== null && $version !== $plan['version']) {
            throw new StaleCheckoutQuote;
        }
        $surcharge = 0;
        if ($live) {
            abort_unless($interval !== 'test' && in_array('video', $plan['features'], true), 422);
            $surcharge = $plan['studio_live'][$interval === 'annual' ? 'annual_amount' : 'monthly_amount'];
            if ($quotedLive !== $surcharge || $version !== $plan['version']) {
                throw new StaleCheckoutQuote;
            }
        }
        $retainBeta = $interval !== 'test' && $plan['studio_live']['beta'] && $user->studio_live_until !== null && in_array('video', $plan['features'], true);
        $plan['order'] = ['studio_live' => $live || $retainBeta, 'base_amount' => $amount, 'live_amount' => $surcharge, 'live_revision' => (int) $user->studio_live_revision];
        $amount += $surcharge;
        if ($autoRenew && ($version !== $plan['version'] || $quotedTotal !== $amount)) {
            throw new StaleCheckoutQuote;
        }
        $reference = 'CuePath'.str_replace('-', '', (string) Str::uuid());
        $id = (string) Str::uuid();
        $attribution = request()->hasSession() ? request()->session()->get('campaign_attribution', []) : [];
        $recipientId = null;
        if (($attribution['expires_at'] ?? 0) > now()->timestamp) {
            $recipientId = DB::table('campaign_recipients')->where('id', $attribution['recipient_id'])->where('user_id', $user->id)
                ->where('last_clicked_at', '>=', now()->subDays(config('campaigns.attribution_days')))->value('id');
        }
        $existingCheckout = DB::transaction(function () use ($user, $reference, $plan, $interval, $amount, $autoRenew, $id, $recipientId, $oneTimeAmount): ?string {
            if ($oneTimeAmount !== null) {
                $owner = User::lockForUpdate()->findOrFail($user->id);
                abort_unless($this->testCheckoutAvailable($owner) && $this->oneTimeTestAmount($owner) === $oneTimeAmount, 422, 'This one-time checkout is no longer available.');
                $pending = $this->testPayments($owner, $oneTimeAmount)->where('status', 'pending')->first();
                if ($pending) {
                    if (! $pending->checkout_url) {
                        throw ValidationException::withMessages(['payment' => 'Your checkout is being prepared. Please try again shortly.']);
                    }

                    return $pending->checkout_url;
                }
            }
            if ($autoRenew) {
                app(SquadAutoRenewals::class)->reserve($user, $reference, $plan, $interval, $amount);
            }
            DB::table('billing_payments')->insert([
                'id' => $id, 'user_id' => $user->id, 'reference' => $reference,
                'interval' => $interval, 'amount' => $amount, 'currency' => config('billing.currency'),
                'email' => $user->email, 'environment' => config('billing.squad.environment'),
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                'plan_slug' => $plan['slug'], 'plan_snapshot' => json_encode($plan, JSON_THROW_ON_ERROR),
                'campaign_recipient_id' => $recipientId,
            ]);

            return null;
        });
        if ($existingCheckout !== null) {
            return $existingCheckout;
        }
        app(CustomerJourney::class)->record('checkout_started', $user, ['interval' => $interval, 'plan_slug' => $plan['slug']]);
        try {
            $response = Http::withToken(config('billing.squad.secret_key'))->acceptJson()->connectTimeout(5)->timeout(20)->post($this->endpoint().'/transaction/initiate', [
                'amount' => $amount, 'email' => $user->email, 'customer_name' => $user->name,
                'currency' => config('billing.currency'), 'initiate_type' => 'inline',
                'transaction_ref' => $reference, 'callback_url' => route('billing.return', $reference),
                'is_recurring' => $autoRenew, 'pass_charge' => false,
                'metadata' => ['payment_id' => $id],
            ])->throw();
            $url = $response->json('data.checkout_url');
            $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
            $allowed = config('billing.squad.environment') === 'live' ? ['pay.squadco.com', 'checkout.squadco.com'] : ['sandbox-pay.squadco.com', 'sandbox-checkout.squadco.com'];
            if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! in_array($host, $allowed, true) || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS)) {
                throw new \RuntimeException('Invalid checkout destination.');
            }
        } catch (Throwable) {
            if ($autoRenew) {
                DB::table('billing_auto_renewals')->where('enrollment_reference', $reference)->where('status', 'pending')
                    ->update(['status' => 'cancelled', 'updated_at' => now()]);
            }
            DB::table('billing_payments')->where('id', $id)->update(['status' => 'initiation_failed', 'updated_at' => now()]);
            app(CustomerJourney::class)->record('checkout_failed', $user, ['interval' => $interval, 'plan_slug' => $plan['slug']]);
            throw ValidationException::withMessages(['payment' => 'Checkout could not be opened. Please try again shortly.']);
        }
        DB::table('billing_payments')->where('id', $id)->update(['checkout_url' => $url, 'updated_at' => now()]);

        return $url;
    }

    public function confirm(string $reference): bool
    {
        $payment = DB::table('billing_payments')->where('reference', $reference)->first();
        abort_unless($payment, 404);
        if ($payment->paid_at !== null) {
            return true;
        }
        abort_unless($this->configured() && $payment->environment === config('billing.squad.environment'), 503, 'Payment verification is temporarily unavailable.');
        try {
            $response = Http::withToken(config('billing.squad.secret_key'))->acceptJson()->connectTimeout(5)->timeout(15)->get($this->endpoint().'/transaction/verify/'.rawurlencode($reference))->throw();
        } catch (Throwable) {
            abort(503, 'Payment verification is temporarily unavailable. Your access will update after verification.');
        }
        $data = $response->json('data');
        abort_unless($response->json('success') === true && is_array($data), 503, 'The payment provider could not confirm this transaction.');
        if (! is_string($data['transaction_status'] ?? null) || strcasecmp($data['transaction_status'], 'success') !== 0) {
            return false;
        }
        $this->validatePayment($payment, $data);

        return DB::transaction(function () use ($payment, $data): bool {
            $owner = User::lockForUpdate()->findOrFail($payment->user_id);
            $locked = DB::table('billing_payments')->where('id', $payment->id)->lockForUpdate()->first();
            if ($locked->paid_at !== null) {
                return true;
            }
            abort_if(DB::table('billing_payments')->where('gateway_reference', $data['gateway_transaction_ref'])->where('id', '!=', $locked->id)->exists(), 422, 'This provider transaction has already been applied.');
            $base = $owner->paid_until?->isFuture() ? $owner->paid_until->copy() : now();
            $until = match ($locked->interval) {
                'test' => $base->addDay(),
                'annual' => $base->addYearNoOverflow(),
                default => $base->addMonthNoOverflow(),
            };
            $order = json_decode($locked->plan_snapshot ?? '{}', true)['order'] ?? [];
            if (($order['studio_live'] ?? false) && (int) $owner->studio_live_revision === $order['live_revision']) {
                $owner->studio_live_until = $until;
            }
            $owner->paid_until = $until;
            $owner->billing_plan_slug = $locked->plan_slug ?: 'paid';
            $owner->billing_interval = $locked->interval;
            $owner->save();
            DB::table('billing_payments')->where('id', $locked->id)->update([
                'status' => 'paid', 'paid_at' => now(), 'access_until' => $until,
                'gateway_reference' => $data['gateway_transaction_ref'], 'updated_at' => now(),
            ]);
            if ($locked->interval !== 'test' && $locked->environment === 'live') {
                app(CustomerJourney::class)->record('payment_confirmed', $owner, ['interval' => $locked->interval, 'plan_slug' => $owner->billing_plan_slug]);
                if ($locked->campaign_recipient_id) {
                    DB::table('campaign_recipients')->where('id', $locked->campaign_recipient_id)->where('user_id', $owner->id)->whereNull('converted_at')
                        ->update(['converted_at' => now(), 'conversion_payment_id' => $locked->id]);
                }
            }

            return true;
        });
    }

    private function validatePayment(stdClass $payment, array $data): void
    {
        $amount = $data['transaction_amount'] ?? null;
        $validAmount = is_int($amount) || (is_string($amount) && ctype_digit($amount));
        abort_unless(
            $validAmount && (int) $amount === (int) $payment->amount
            && ($data['transaction_ref'] ?? null) === $payment->reference
            && ($data['transaction_currency_id'] ?? null) === $payment->currency
            && is_string($data['email'] ?? null) && Str::lower($data['email']) === Str::lower($payment->email)
            && is_string($data['gateway_transaction_ref'] ?? null) && strlen($data['gateway_transaction_ref']) > 0 && strlen($data['gateway_transaction_ref']) <= 255,
            422, 'The verified payment does not match this order. Contact support with your payment reference.',
        );
    }
}
