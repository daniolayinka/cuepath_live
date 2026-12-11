<?php

namespace App;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CampaignAudience
{
    public const SUBSCRIPTIONS = ['any', 'active_paid', 'renewal_due', 'expired_1_7', 'expired_8_30', 'expired_30_plus', 'free', 'abandoned_checkout', 'onboarding'];

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return ['subscription' => 'any', 'activity' => 'any', 'workspace_role' => 'owners', 'plan_slugs' => [], 'tags_any' => [], 'user_ids' => [], 'engagement' => 'any', 'engagement_campaign_id' => null];
    }

    /** @return array<string, mixed> */
    public function validationRules(string $prefix = 'audience_rules'): array
    {
        return [$prefix => ['required', 'array:subscription,activity,workspace_role,plan_slugs,tags_any,user_ids,engagement,engagement_campaign_id'],
            $prefix.'.subscription' => ['required', Rule::in(self::SUBSCRIPTIONS)],
            $prefix.'.activity' => ['required', Rule::in(['any', 'active_30', 'inactive_30'])],
            $prefix.'.workspace_role' => ['required', Rule::in(['owners', 'members', 'all'])],
            $prefix.'.plan_slugs' => ['present', 'array', 'max:30'], $prefix.'.plan_slugs.*' => ['required', 'string', 'max:40'],
            $prefix.'.tags_any' => ['present', 'array', 'max:30'], $prefix.'.tags_any.*' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            $prefix.'.user_ids' => ['present', 'array', 'max:1000'], $prefix.'.user_ids.*' => ['required', 'integer', 'exists:users,id'],
            $prefix.'.engagement' => ['required', Rule::in(['any', 'clicked', 'recorded_open', 'no_recorded_engagement'])],
            $prefix.'.engagement_campaign_id' => ['nullable', 'required_unless:'.$prefix.'.engagement,any', 'integer', 'exists:email_campaigns,id']];
    }

    /** @param array<string, mixed> $rules */
    public function query(array $rules, bool $cooldown = true, bool $includePending = true): Builder
    {
        $rules = [...$this->defaults(), ...$rules];
        $query = User::query()->leftJoin('users as owners', 'owners.id', '=', DB::raw('COALESCE(users.account_owner_id, users.id)'))
            ->select('users.*')->where('users.is_active', true)->where('owners.is_active', true)->whereNull('users.staff_role')->whereNull('owners.staff_role')
            ->whereNotNull('users.email_verified_at')->where('users.marketing_opt_in', true)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('email_suppressions')->whereColumn('email_suppressions.email', DB::raw('LOWER(users.email)')));
        if ($rules['workspace_role'] !== 'all') {
            $rules['workspace_role'] === 'owners' ? $query->whereNull('users.account_owner_id') : $query->whereNotNull('users.account_owner_id');
        }
        $now = now();
        $activeGift = fn ($query) => $query->whereNull('owners.complimentary_until')->orWhere('owners.complimentary_until', '<=', $now);
        $expired = fn ($query) => $query->where('owners.paid_until', '<=', $now)->where($activeGift);
        switch ($rules['subscription']) {
            case 'active_paid':
                $query->where('owners.paid_until', '>', $now);
                break;
            case 'renewal_due':
                $query->whereBetween('owners.paid_until', [$now, $now->copy()->addDays(7)])->where($activeGift);
                break;
            case 'expired_1_7':
                $query->where($expired)->where('owners.paid_until', '>=', $now->copy()->subDays(7));
                break;
            case 'expired_8_30':
                $query->where($expired)->where('owners.paid_until', '>=', $now->copy()->subDays(30))->where('owners.paid_until', '<', $now->copy()->subDays(7));
                break;
            case 'expired_30_plus':
                $query->where($expired)->where('owners.paid_until', '<', $now->copy()->subDays(30));
                break;
            case 'free':
                $query->whereNull('owners.paid_until')->where($activeGift);
                break;
            case 'abandoned_checkout':
                $query->where(fn ($query) => $query->whereNull('owners.paid_until')->orWhere('owners.paid_until', '<=', $now))->where($activeGift)
                    ->whereExists(fn ($query) => $query->selectRaw('1')->from('billing_payments as attempts')->whereColumn('attempts.user_id', 'owners.id')
                        ->where('attempts.environment', 'live')->where('attempts.interval', '!=', 'test')->whereIn('attempts.status', ['pending', 'initiation_failed'])
                        ->where('attempts.created_at', '<=', $now->copy()->subDay())->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('billing_payments as newer')
                        ->whereColumn('newer.user_id', 'owners.id')->where('newer.environment', 'live')->where('newer.interval', '!=', 'test')->whereColumn('newer.created_at', '>', 'attempts.created_at')));
                break;
            case 'onboarding':
                $query->where('users.onboarding_required', true);
                break;
        }
        if ($rules['activity'] !== 'any') {
            $activity = fn ($query) => $query->selectRaw('1')->from('customer_journey_events')->whereColumn('customer_journey_events.user_id', 'users.id')->whereIn('event', ['studio_opened', 'studio_used'])->where('occurred_at', '>=', $now->copy()->subDays(30));
            if ($rules['activity'] === 'active_30') {
                $query->whereExists($activity);
            } else {
                $since = DB::table('customer_journey_events')->min('occurred_at');
                if (! $since || $since > $now->copy()->subDays(30)->toDateTimeString()) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('users.created_at', '<=', $now->copy()->subDays(30))->whereNotExists($activity);
                }
            }
        }
        if ($rules['plan_slugs']) {
            $query->whereIn(DB::raw("CASE WHEN owners.complimentary_until > '".$now->toDateTimeString()."' THEN COALESCE(owners.complimentary_plan_slug, 'paid') ELSE COALESCE(owners.billing_plan_slug, 'paid') END"), $rules['plan_slugs']);
        }
        if ($rules['tags_any']) {
            $query->where(function ($query) use ($rules): void {
                foreach ($rules['tags_any'] as $tag) {
                    $query->orWhereJsonContains('users.customer_tags', $tag);
                }
            });
        }
        if ($rules['user_ids']) {
            $query->whereIn('users.id', $rules['user_ids']);
        }
        if ($rules['engagement'] !== 'any') {
            $query->whereExists(function ($query) use ($rules): void {
                $query->selectRaw('1')->from('campaign_recipients as engagement')->whereColumn('engagement.user_id', 'users.id')->where('engagement.campaign_id', $rules['engagement_campaign_id']);
                match ($rules['engagement']) {
                    'clicked' => $query->whereNotNull('engagement.first_clicked_at'),
                    'recorded_open' => $query->whereNotNull('engagement.first_opened_at'),
                    default => $query->whereNotNull('engagement.accepted_at')->whereNull('engagement.first_opened_at')->whereNull('engagement.first_clicked_at'),
                };
            });
        }
        if ($includePending) {
            $query->whereNotExists(fn ($pending) => $pending->selectRaw('1')->from('campaign_recipients as pending')->whereColumn('pending.email', DB::raw('LOWER(users.email)'))->whereIn('pending.status', ['queued', 'sending']))
                ->whereNotExists(fn ($pending) => $pending->selectRaw('1')->from('subscription_followups as pending')->whereColumn('pending.user_id', 'users.id')->whereIn('pending.status', ['queued', 'sending']));
        }
        if ($cooldown && config('campaigns.contact_cooldown_hours') > 0) {
            $since = $now->copy()->subHours(config('campaigns.contact_cooldown_hours'));
            $query->whereNotExists(fn ($query) => $query->selectRaw('1')->from('campaign_recipients as previous')->whereColumn('previous.email', DB::raw('LOWER(users.email)'))->where(fn ($query) => $query->where('previous.accepted_at', '>', $since)->orWhere(fn ($query) => $query->where('previous.status', 'outcome_unknown')->where('previous.failed_at', '>', $since))))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('subscription_followups as previous')->whereColumn('previous.user_id', 'users.id')->where('previous.accepted_at', '>', $since));
        }

        return $query;
    }
}
