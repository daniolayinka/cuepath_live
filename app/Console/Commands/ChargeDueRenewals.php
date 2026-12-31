<?php

namespace App\Console\Commands;

use App\Models\User;
use App\PlanCatalog;
use App\SquadPayments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

class ChargeDueRenewals extends Command
{
    protected $signature = 'billing:renew-due';

    protected $description = 'Charge explicitly enrolled Studio renewals and reconcile outstanding charges';

    public function handle(SquadPayments $payments, PlanCatalog $catalog): int
    {
        if (! $payments->configured()) {
            return self::SUCCESS;
        }

        $failed = false;
        $outstanding = DB::table('billing_payments')->where('reference', 'like', 'CuePathR%')
            ->where('status', 'pending')->where('environment', config('billing.squad.environment'));
        foreach ($outstanding->lazyById(100, 'id') as $payment) {
            try {
                $this->settle($payments, $payment->reference);
            } catch (Throwable) {
                logger()->warning('Automatic renewal verification unavailable', ['reference' => $payment->reference]);
                $failed = true;
            }
        }

        $due = DB::table('billing_auto_renewals')->where('status', 'active')
            ->where('environment', config('billing.squad.environment'))->where('next_charge_at', '<=', now());
        foreach ($due->lazyById(100, 'user_id') as $dueRenewal) {
            try {
                $this->process($dueRenewal->user_id, $payments, $catalog);
            } catch (Throwable) {
                // Provider exceptions may contain the card token. Identify the account only.
                logger()->warning('Automatic renewal awaiting reconciliation', ['user_id' => $dueRenewal->user_id]);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function process(int $userId, SquadPayments $payments, PlanCatalog $catalog): void
    {
        $reference = DB::transaction(function () use ($userId, $catalog): ?string {
            $user = User::lockForUpdate()->findOrFail($userId);
            $renewal = DB::table('billing_auto_renewals')->where('user_id', $userId)->lockForUpdate()->first();
            if (! $this->due($renewal)) {
                return null;
            }

            $reference = $this->reference($renewal);
            $receipt = DB::table('billing_payments')->where('reference', $reference)->first();
            if ($receipt && ! $receipt->paid_at) {
                return null;
            }

            $through = collect([$user->paid_until, $user->complimentary_until, $user->trial_ends_at])
                ->filter(fn ($date) => $date?->isFuture())->max();
            if ($through) {
                DB::table('billing_auto_renewals')->where('user_id', $userId)->update(['next_charge_at' => $through, 'updated_at' => now()]);

                return null;
            }

            $snapshot = json_decode($renewal->plan_snapshot, true, flags: JSON_THROW_ON_ERROR);
            if ($receipt || ! $this->termsMatch($user, $renewal, $snapshot, $catalog)) {
                DB::table('billing_auto_renewals')->where('user_id', $userId)->update(['status' => 'review_required', 'updated_at' => now()]);

                return null;
            }

            $snapshot['order']['auto_renewal_reference'] = $renewal->enrollment_reference;
            DB::table('billing_payments')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $userId, 'reference' => $reference,
                'interval' => $renewal->interval, 'amount' => $renewal->amount, 'currency' => $renewal->currency,
                'email' => $user->email, 'environment' => $renewal->environment, 'status' => 'pending',
                'plan_slug' => $renewal->plan_slug, 'plan_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $reference;
        });

        if (! $reference) {
            return;
        }

        // Commit the unique invoice before submitting. After any ambiguous failure, verify only.
        $sent = DB::transaction(function () use ($userId, $reference, $payments, $catalog): bool {
            $user = User::lockForUpdate()->findOrFail($userId);
            $renewal = DB::table('billing_auto_renewals')->where('user_id', $userId)->lockForUpdate()->first();
            if (! $this->due($renewal) || $reference !== $this->reference($renewal)) {
                return false;
            }
            if ($user->paid_until?->isFuture() || $user->trial_ends_at?->isFuture() || $user->complimentary_until?->isFuture()
                || ! $this->termsMatch($user, $renewal, json_decode($renewal->plan_snapshot, true, flags: JSON_THROW_ON_ERROR), $catalog)) {
                DB::table('billing_auto_renewals')->where('user_id', $userId)->update(['status' => 'review_required', 'updated_at' => now()]);

                return false;
            }
            Http::withToken(config('billing.squad.secret_key'))->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(15)
                ->post($payments->endpoint().'/transaction/charge_card', [
                    'amount' => (int) $renewal->amount, 'token_id' => Crypt::decryptString($renewal->token),
                    'transaction_ref' => $reference,
                ]);

            return true;
        });
        if ($sent) {
            $this->settle($payments, $reference);
        } else {
            DB::table('billing_payments')->where('reference', $reference)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'updated_at' => now()]);
        }
    }

    private function settle(SquadPayments $payments, string $reference): void
    {
        $receipt = DB::table('billing_payments')->where('reference', $reference)->first();
        try {
            if (! $payments->confirm($reference)) {
                return;
            }
        } finally {
            // An unresolved submission must never produce a second debit for the same term.
            if (now()->subDay()->gte($receipt->created_at)) {
                $marked = DB::table('billing_payments')->where('reference', $reference)->whereNull('paid_at')
                    ->update(['status' => 'needs_review', 'updated_at' => now()]);
                if ($marked) {
                    DB::table('billing_auto_renewals')->where('enrollment_reference', json_decode($receipt->plan_snapshot, true)['order']['auto_renewal_reference'])
                        ->where('status', 'active')->update(['status' => 'review_required', 'updated_at' => now()]);
                    logger()->warning('Automatic renewal requires payment reconciliation', ['reference' => $reference]);
                }
            }
        }
        $paid = DB::table('billing_payments')->where('reference', $reference)->first();
        DB::table('billing_auto_renewals')->where('enrollment_reference', json_decode($paid->plan_snapshot, true)['order']['auto_renewal_reference'])
            ->where('status', 'active')->where('next_charge_at', '<', $paid->access_until)->update(['next_charge_at' => $paid->access_until, 'updated_at' => now()]);
    }

    private function reference(stdClass $renewal): string
    {
        return 'CuePathR'.hash('sha256', $renewal->enrollment_reference.'|'.$renewal->next_charge_at);
    }

    private function due(?stdClass $renewal): bool
    {
        return $renewal && $renewal->status === 'active' && $renewal->environment === config('billing.squad.environment')
            && $renewal->next_charge_at && now()->gte($renewal->next_charge_at);
    }

    private function termsMatch(User $user, stdClass $renewal, array $snapshot, PlanCatalog $catalog): bool
    {
        if (! $user->isOwner() || ! $user->is_active || ! $renewal->token || ! in_array($renewal->interval, ['monthly', 'annual'], true)
            || $renewal->currency !== config('billing.currency') || ($user->billing_plan_slug ?: 'paid') !== $renewal->plan_slug
            || ($user->billing_interval !== 'test' && $user->billing_interval !== $renewal->interval)) {
            return false;
        }

        $originalEmail = DB::table('billing_payments')->where('reference', $renewal->enrollment_reference)->value('email');
        if (! $originalEmail || strcasecmp($originalEmail, $user->email) !== 0
            || ($renewal->plan_slug !== 'paid' && ! DB::table('billing_plans')->where('slug', $renewal->plan_slug)->exists())) {
            return false;
        }
        DB::table('billing_plans')->where('slug', $renewal->plan_slug)->lockForUpdate()->first();
        $plan = $catalog->find($renewal->plan_slug);
        $order = $snapshot['order'];
        $key = $renewal->interval === 'annual' ? 'annual_amount' : 'monthly_amount';
        $live = (bool) $order['studio_live'];
        $liveAmount = $live ? $plan['studio_live'][$key] : 0;

        return $plan['active'] && $plan['public'] && (int) $renewal->amount > 0
            && (int) $snapshot['version'] === $plan['version']
            && (int) $order['base_amount'] === $plan[$key] && (int) $order['live_amount'] === $liveAmount
            && (int) $renewal->amount === $plan[$key] + $liveAmount
            && (int) $order['live_revision'] === (int) $user->studio_live_revision
            && (! $live || in_array('video', $plan['features'], true));
    }
}
