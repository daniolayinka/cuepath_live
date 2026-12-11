<?php

namespace App;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CustomerJourney
{
    public function customers(): Builder
    {
        $payment = "(SELECT status FROM billing_payments WHERE billing_payments.user_id = users.id AND environment = 'live' AND `interval` <> 'test' ORDER BY created_at DESC, id DESC LIMIT 1)";
        $stage = "CASE WHEN email_verified_at IS NULL THEN 'unverified' WHEN onboarding_required = 1 THEN 'onboarding' WHEN paid_until > ? OR complimentary_until > ? THEN 'active_access' WHEN paid_until IS NOT NULL THEN 'expired' WHEN ".$payment." = 'pending' THEN 'checkout_pending' WHEN ".$payment." = 'initiation_failed' THEN 'checkout_failed' ELSE 'free_workspace' END";

        return User::query()->whereNull('account_owner_id')->whereNull('staff_role')->select('users.*')->selectRaw($stage.' AS journey_stage', [now(), now()]);
    }

    /** @param array<string, mixed> $context */
    public function record(string $event, ?User $user = null, array $context = [], ?Request $request = null): void
    {
        if ($user?->staff_role) {
            return;
        }
        $visitor = $request?->hasSession() ? $this->visitor($request) : null;
        if ($request?->hasSession()) {
            $context = [...$request->session()->get('journey_acquisition', []), ...$context];
        }
        try {
            DB::table('customer_journey_events')->insert(['user_id' => $user?->id, 'visitor_id' => $visitor, 'event' => $event,
                'context' => json_encode(array_intersect_key($context, array_flip(['page', 'interval', 'plan_slug', 'source', 'medium', 'campaign'])), JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
        } catch (QueryException) {
            Log::warning('Customer journey event could not be recorded', ['event' => $event]);
        }
    }

    public function visitor(Request $request): string
    {
        $visitor = $request->session()->get('journey_visitor_id');
        if (! is_string($visitor) || ! Str::isUuid($visitor)) {
            $visitor = (string) Str::uuid();
            $request->session()->put('journey_visitor_id', $visitor);
        }

        return $visitor;
    }

    public function captureAcquisition(Request $request): void
    {
        if ($request->session()->has('journey_acquisition')) {
            return;
        }
        $values = [];
        foreach (['source', 'medium', 'campaign'] as $field) {
            $value = $request->query('utm_'.$field);
            if (is_string($value) && preg_match('/^[\pL\pN _.\-]{1,100}$/u', $value)) {
                $values[$field] = $value;
            }
        }
        $request->session()->put('journey_acquisition', $values);
    }

    public function stage(User $user): string
    {
        if (isset($user->journey_stage)) {
            return $user->journey_stage;
        }
        if (! $user->hasVerifiedEmail()) {
            return 'unverified';
        }
        if ($user->onboarding_required) {
            return 'onboarding';
        }
        if ($user->paid_until?->isFuture() || $user->complimentary_until?->isFuture()) {
            return 'active_access';
        }
        if ($user->paid_until) {
            return 'expired';
        }
        $payment = DB::table('billing_payments')->where('user_id', $user->id)->where('interval', '!=', 'test')->where('environment', 'live')->latest()->first();

        return match ($payment?->status) {
            'pending' => 'checkout_pending', 'initiation_failed' => 'checkout_failed', default => 'free_workspace'
        };
    }

    public function followupEligible(User $user): bool
    {
        $activity = DB::table('customer_journey_events')->where('user_id', $user->id)->max('occurred_at');
        $checkout = DB::table('billing_payments')->where('user_id', $user->id)->where('environment', 'live')->where('interval', '!=', 'test')->max('created_at');
        $quietSince = max($user->created_at->toDateTimeString(), $activity ?? '', $checkout ?? '');

        return $user->is_active && $user->hasVerifiedEmail() && $user->isOwner() && ! $user->staff_role && $user->marketing_opt_in
            && $quietSince < now()->subDay()->toDateTimeString() && $this->stage($user) !== 'active_access'
            && ! DB::table('email_suppressions')->where('email', Str::lower(trim($user->email)))->exists()
            && ! DB::table('campaign_recipients')->where('user_id', $user->id)->where('accepted_at', '>', now()->subDays(3))->exists()
            && ! DB::table('subscription_followups')->where('user_id', $user->id)->where(function ($query): void {
                $query->whereIn('status', ['queued', 'sending'])->orWhere('accepted_at', '>', now()->subDays(3));
            })->exists();
    }
}
