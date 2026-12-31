<?php

namespace App;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use stdClass;

class SquadAutoRenewals
{
    public function details(User $user): ?array
    {
        if (! $user->isOwner()) {
            return null;
        }
        $row = DB::table('billing_auto_renewals')->where('user_id', $user->id)->first(['status', 'next_charge_at', 'amount', 'currency', 'interval', 'plan_slug']);
        if ($row && $row->next_charge_at) {
            $row->next_charge_at = Carbon::parse($row->next_charge_at)->utc()->toIso8601String();
        }

        return $row ? (array) $row : null;
    }

    public function reserve(User $user, string $reference, array $plan, string $interval, int $amount): void
    {
        // The caller's transaction also creates the corresponding payment order.
        $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        abort_unless($owner->isOwner() && $owner->is_active, 403);
        if ($owner->complimentary_until?->isFuture()) {
            throw ValidationException::withMessages(['auto_renew' => 'You can choose automatic renewal after your complimentary access ends.']);
        }

        $prior = DB::table('billing_auto_renewals')->where('user_id', $user->id)->lockForUpdate()->first();
        if ($prior && $prior->status !== 'cancelled') {
            throw ValidationException::withMessages(['auto_renew' => 'Cancel the existing automatic renewal before enrolling again.']);
        }
        DB::table('billing_auto_renewals')->updateOrInsert(['user_id' => $user->id], [
            'enrollment_reference' => $reference, 'environment' => config('billing.squad.environment'),
            'status' => 'pending', 'token' => null, 'next_charge_at' => null,
            'amount' => $amount, 'currency' => config('billing.currency'), 'interval' => $interval, 'plan_slug' => $plan['slug'],
            'plan_snapshot' => json_encode($plan, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function acceptVerifiedToken(stdClass $payment, array $body): void
    {
        $query = DB::table('billing_auto_renewals')->where('enrollment_reference', $payment->reference)
            ->where('user_id', $payment->user_id)->where('environment', config('billing.squad.environment'))->where('status', 'pending');
        if (! $query->exists()) {
            return;
        }
        abort_unless($payment->paid_at && ($body['transaction_ref'] ?? null) === $payment->reference
            && ($body['gateway_ref'] ?? null) === $payment->gateway_reference
            && is_string($body['email'] ?? null) && strcasecmp($body['email'], $payment->email) === 0
            && ($body['currency'] ?? null) === $payment->currency
            && (string) ($body['amount'] ?? '') === (string) $payment->amount, 422);
        $token = data_get($body, 'payment_information.token_id');
        if (strtolower((string) data_get($body, 'payment_information.payment_type')) !== 'card' || ! is_string($token) || trim($token) === '') {
            $query->update(['status' => 'review_required', 'updated_at' => now()]);

            return;
        }
        abort_if(strlen($token) > 2048, 422);
        $query->update(['status' => 'active', 'token' => Crypt::encryptString($token),
            'next_charge_at' => $payment->access_until, 'updated_at' => now()]);
    }

    public function cancel(User $user, SquadPayments $squad): void
    {
        abort_unless($user->isOwner(), 403);
        $row = DB::transaction(function () use ($user) {
            $query = DB::table('billing_auto_renewals')->where('user_id', $user->id);
            $row = $query->lockForUpdate()->first();
            if ($row && $row->status !== 'cancelled') {
                $query->update(['status' => $row->token ? 'cancellation_pending' : 'cancelled', 'next_charge_at' => null, 'updated_at' => now()]);
            }

            return $row;
        });
        if (! $row || ! $row->token || $row->status === 'cancelled') {
            return;
        }
        abort_unless($squad->configured() && $row->environment === config('billing.squad.environment'), 503);
        try {
            $response = Http::withToken(config('billing.squad.secret_key'))->acceptJson()->withoutRedirecting()->timeout(15)
                ->patch($squad->endpoint().'/transaction/cancel/recurring', ['auth_code' => [Crypt::decryptString($row->token)]]);
            $revoked = $response->successful() && $response->json('success') === true;
        } catch (ConnectionException) {
            $revoked = false;
        }
        if (! $revoked) {
            throw ValidationException::withMessages(['auto_renew' => 'Future CuePath renewals are stopped. Retry cancellation to finish removing the card token with Squad.']);
        }
        DB::table('billing_auto_renewals')->where('enrollment_reference', $row->enrollment_reference)
            ->where('status', 'cancellation_pending')->update(['status' => 'cancelled', 'token' => null, 'updated_at' => now()]);
    }
}
