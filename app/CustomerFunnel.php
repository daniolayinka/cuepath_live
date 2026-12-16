<?php

namespace App;

use Illuminate\Support\Facades\DB;

class CustomerFunnel
{
    /** @return array<string, mixed> */
    public function report(int $days = 30): array
    {
        $from = now()->subDays($days)->startOfDay()->toDateTimeString();
        $until = now()->toDateTimeString();
        $counts = ['registered' => 0, 'verified' => 0, 'onboarded' => 0, 'checkout' => 0, 'paid' => 0];
        $registered = DB::table('customer_journey_events')->where('event', 'registered')->whereNotNull('user_id')
            ->groupBy('user_id')->selectRaw('user_id, MIN(occurred_at) AS registered_at');
        DB::table('users')->joinSub($registered, 'registrations', 'registrations.user_id', '=', 'users.id')->whereNull('users.staff_role')->whereNull('users.account_owner_id')
            ->whereBetween('registrations.registered_at', [$from, $until])->select(['users.id', 'users.email_verified_at', 'registrations.registered_at'])
            ->orderBy('users.id')->chunkById(100, function ($users) use (&$counts, $until): void {
                $ids = $users->pluck('id');
                $events = DB::table('customer_journey_events')->whereIn('user_id', $ids)->where('occurred_at', '<=', $until)->whereIn('event', ['email_verified', 'onboarding_completed'])->get()->groupBy('user_id');
                $payments = DB::table('billing_payments')->whereIn('user_id', $ids)->where('environment', 'live')->where('interval', '!=', 'test')->where('created_at', '<=', $until)->get()->groupBy('user_id');
                foreach ($users as $user) {
                    $counts['registered']++;
                    $history = $events->get($user->id, collect());
                    $verified = $history->where('event', 'email_verified')->where('occurred_at', '>=', $user->registered_at)->min('occurred_at');
                    $verified ??= $user->email_verified_at && $user->email_verified_at >= $user->registered_at && $user->email_verified_at <= $until ? $user->email_verified_at : null;
                    if (! $verified) {
                        continue;
                    }
                    $counts['verified']++;
                    $onboarded = $history->where('event', 'onboarding_completed')->where('occurred_at', '>=', $verified)->min('occurred_at');
                    if (! $onboarded) {
                        continue;
                    }
                    $counts['onboarded']++;
                    $ledger = $payments->get($user->id, collect())->where('created_at', '>=', $onboarded);
                    $checkout = $ledger->min('created_at');
                    if (! $checkout) {
                        continue;
                    }
                    $counts['checkout']++;
                    if ($ledger->where('status', 'paid')->whereNotNull('paid_at')->where('paid_at', '>=', $checkout)->where('paid_at', '<=', $until)->isNotEmpty()) {
                        $counts['paid']++;
                    }
                }
            }, 'users.id', 'id');
        $labels = ['registered' => 'Tracked signups', 'verified' => 'Email verified', 'onboarded' => 'Onboarding completed', 'checkout' => 'Live checkout started', 'paid' => 'Verified live payment'];
        $steps = [];
        $previous = null;
        foreach ($counts as $key => $count) {
            $steps[] = ['key' => $key, 'label' => $labels[$key], 'count' => $count, 'dropoff' => $previous === null ? null : $previous - $count,
                'conversion_rate' => $previous ? round(100 * $count / $previous, 1) : null];
            $previous = $count;
        }
        $landings = DB::table('customer_journey_events')->where('event', 'page_view')->whereNotNull('visitor_id')
            ->whereIn('context->page', ['public.home', 'public.features', 'pricing', 'public.blog'])->groupBy('visitor_id')
            ->selectRaw('visitor_id, MIN(occurred_at) AS first_visit')->havingRaw('MIN(occurred_at) BETWEEN ? AND ?', [$from, $until]);
        $visitors = DB::query()->fromSub(clone $landings, 'landings')->count();
        $converted = DB::query()->fromSub($landings, 'landings')->whereExists(function ($query) use ($until): void {
            $query->selectRaw('1')->from('customer_journey_events as registrations')->join('users', 'users.id', '=', 'registrations.user_id')
                ->whereNull('users.staff_role')->whereNull('users.account_owner_id')->where('registrations.event', 'registered')
                ->whereColumn('registrations.visitor_id', 'landings.visitor_id')->whereColumn('registrations.occurred_at', '>=', 'landings.first_visit')->where('registrations.occurred_at', '<=', $until);
        })->count();
        $sourceExpression = DB::connection()->getQueryGrammar()->wrap('visits.context->source');
        $sources = DB::query()->fromSub(clone $landings, 'landings')->join('customer_journey_events as visits', function ($join): void {
            $join->on('visits.visitor_id', '=', 'landings.visitor_id')->on('visits.occurred_at', '=', 'landings.first_visit')->where('visits.event', 'page_view');
        })->selectRaw("COALESCE({$sourceExpression}, ?) AS source, COUNT(DISTINCT landings.visitor_id) AS visitors", ['direct / unknown'])
            ->groupBy('source')->orderByDesc('visitors')->limit(10)->get();

        return ['from' => $from, 'until' => $until, 'days' => $days, 'steps' => $steps, 'sources' => $sources,
            'visitors' => $visitors, 'registered_visitors' => $converted, 'visit_to_signup_rate' => $visitors ? round(100 * $converted / $visitors, 1) : null];
    }
}
