<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

class SquadPayments
{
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
        return config('billing.test_checkout.enabled') && $user->isOwner()
            && in_array(Str::lower($user->email), array_map(fn ($email) => Str::lower($email), config('billing.test_checkout.emails', [])), true);
    }

    public function testCheckoutDetails(User $user): ?array
    {
        return $this->testCheckoutAvailable($user) ? ['amount' => 50000, 'days' => 1] : null;
    }

    private function endpoint(): string
    {
        return config('billing.squad.environment') === 'live' ? 'https://api-d.squadco.com' : 'https://sandbox-api-d.squadco.com';
    }

    public function initiate(User $user, string $interval): string
    {
        abort_unless($this->configured(), 503, 'Payments are not available yet. Please try again later.');
        abort_unless(in_array($interval, ['monthly', 'annual', 'test'], true), 422);
        if ($interval === 'test') {
            abort_unless($this->testCheckoutAvailable($user), 403, 'This checkout is restricted to the payment test account.');
        }
        $amount = $interval === 'test' ? 50000 : config('billing.prices.'.$interval);
        abort_unless(is_int($amount) && $amount > 0, 422);
        $reference = 'CuePath'.str_replace('-', '', (string) Str::uuid());
        $id = (string) Str::uuid();
        DB::table('billing_payments')->insert([
            'id' => $id, 'user_id' => $user->id, 'reference' => $reference,
            'interval' => $interval, 'amount' => $amount, 'currency' => config('billing.currency'),
            'email' => $user->email, 'environment' => config('billing.squad.environment'),
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $response = Http::withToken(config('billing.squad.secret_key'))->acceptJson()->connectTimeout(5)->timeout(20)->post($this->endpoint().'/transaction/initiate', [
                'amount' => $amount, 'email' => $user->email, 'customer_name' => $user->name,
                'currency' => config('billing.currency'), 'initiate_type' => 'inline',
                'transaction_ref' => $reference, 'callback_url' => route('billing.return', $reference),
                'is_recurring' => false, 'pass_charge' => false,
                'metadata' => ['payment_id' => $id],
            ])->throw();
            $url = $response->json('data.checkout_url');
            $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;
            $allowed = config('billing.squad.environment') === 'live' ? ['pay.squadco.com', 'checkout.squadco.com'] : ['sandbox-pay.squadco.com', 'sandbox-checkout.squadco.com'];
            if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! in_array($host, $allowed, true) || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS)) {
                throw new \RuntimeException('Invalid checkout destination.');
            }
        } catch (Throwable) {
            DB::table('billing_payments')->where('id', $id)->update(['status' => 'initiation_failed', 'updated_at' => now()]);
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
        if (($data['transaction_status'] ?? null) !== 'Success') {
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
            $owner->paid_until = $until;
            $owner->billing_interval = $locked->interval;
            $owner->save();
            DB::table('billing_payments')->where('id', $locked->id)->update([
                'status' => 'paid', 'paid_at' => now(), 'access_until' => $until,
                'gateway_reference' => $data['gateway_transaction_ref'], 'updated_at' => now(),
            ]);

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
