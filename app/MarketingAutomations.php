<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

class MarketingAutomations
{
    public const TYPES = [
        'welcome' => 'Welcome · within 7 days of signup',
        'onboarding' => 'Incomplete onboarding · quiet for 24 hours',
        'abandoned_checkout' => 'Incomplete checkout · 24 hours to 7 days old',
        'renewal_due' => 'Renewal due · within 7 days',
        'expired' => 'Expired subscription · 3 to 30 days ago',
        'inactive' => 'Re-engagement · inactive for 30 days',
    ];

    /** @return array<string, mixed> */
    public function audience(string $trigger): array
    {
        return [...app(CampaignAudience::class)->defaults(), 'subscription' => match ($trigger) {
            'onboarding' => 'onboarding', 'abandoned_checkout' => 'abandoned_checkout', 'renewal_due' => 'renewal_due', default => 'any',
        }, 'activity' => $trigger === 'inactive' ? 'inactive_30' : 'any'];
    }

    public function triggerKey(string $trigger, User $user): ?string
    {
        $key = null;
        $quietAt = max($user->created_at->toDateTimeString(), DB::table('customer_journey_events')->where('user_id', $user->id)->max('occurred_at') ?? '');
        if ($trigger === 'welcome' && $user->created_at->gte(now()->subDays(7))) {
            $key = $user->created_at->toDateTimeString();
        } elseif ($trigger === 'onboarding' && $user->onboarding_required && $quietAt <= now()->subDay()->toDateTimeString() && $user->created_at->gte(now()->subDays(30))) {
            $key = $user->created_at->toDateTimeString();
        } elseif ($trigger === 'abandoned_checkout') {
            $payment = DB::table('billing_payments')->where('user_id', $user->id)->where('environment', 'live')->where('interval', '!=', 'test')->orderByDesc('created_at')->orderByDesc('id')->first();
            if ($payment && in_array($payment->status, ['pending', 'initiation_failed'], true) && $payment->created_at <= now()->subDay()->toDateTimeString() && $payment->created_at >= now()->subDays(7)->toDateTimeString()) {
                $key = (string) $payment->id;
            }
        } elseif ($trigger === 'renewal_due' && $user->paid_until?->isFuture() && $user->paid_until->lte(now()->addDays(7))) {
            $key = $user->paid_until->toDateTimeString();
        } elseif ($trigger === 'expired' && $user->paid_until?->lte(now()->subDays(3)) && $user->paid_until->gte(now()->subDays(30)) && ! $user->complimentary_until?->isFuture()) {
            $key = $user->paid_until->toDateTimeString();
        } elseif ($trigger === 'inactive') {
            $last = DB::table('customer_journey_events')->where('user_id', $user->id)->whereIn('event', ['studio_opened', 'studio_used'])->max('occurred_at');
            $since = DB::table('customer_journey_events')->min('occurred_at');
            if ($since && $since <= now()->subDays(30)->toDateTimeString() && $user->created_at->lte(now()->subDays(30)) && (! $last || $last <= now()->subDays(30)->toDateTimeString())) {
                $key = $last ?: $user->created_at->toDateTimeString();
            }
        }

        return $key === null ? null : hash('sha256', $trigger.':'.$key);
    }

    /** @param array<string, string> $template @return array<string, mixed> */
    public function draft(string $trigger, array $template): array
    {
        $path = match ($trigger) {
            'welcome', 'inactive' => '/studio', 'onboarding' => '/onboarding', default => '/billing'
        };
        $url = rtrim(config('customer.app_url'), '/').$path;

        return ['subject' => $template['subject'], 'preheader' => $template['preheader'] ?? '', 'body_format' => 'blocks', 'body_blocks' => [
            ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'html' => nl2br(e($template['body']))],
            ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'html' => '<a href="'.e($url).'">'.($path === '/billing' ? 'Manage your subscription' : 'Open your workspace').'</a>'],
        ], 'audience_rules' => $this->audience($trigger)];
    }

    public function dispatchDue(): int
    {
        $total = 0;
        DB::table('marketing_automation_rules')->where('enabled', true)->orderBy('id')->each(function (stdClass $rule) use (&$total): void {
            Cache::lock('marketing-automation:'.$rule->id, 120)->get(function () use ($rule, &$total): void {
                $actor = User::find($rule->approved_by);
                if (! $actor || ! StaffAccess::allows($actor, 'admin.send_campaigns')) {
                    return;
                }
                app(CampaignAudience::class)->query($this->audience($rule->trigger))->orderBy('users.id')->chunkById(100, function ($users) use ($rule, $actor, &$total): void {
                    $total += DB::transaction(function () use ($users, $rule, $actor): int {
                        $current = DB::table('marketing_automation_rules')->where('id', $rule->id)->lockForUpdate()->first();
                        if (! $current->enabled || $current->version !== $rule->version) {
                            return 0;
                        }
                        $selected = [];
                        foreach ($users as $user) {
                            $key = $this->triggerKey($rule->trigger, $user);
                            if ($key && ! DB::table('marketing_automation_deliveries')->where('rule_id', $rule->id)->where('user_id', $user->id)->where('trigger_key', $key)->exists()) {
                                $selected[$user->id] = $key;
                            }
                        }
                        if ($selected === []) {
                            return 0;
                        }
                        $service = app(CampaignService::class);
                        $draft = $this->draft($rule->trigger, $service->decode($rule->template));
                        $draft['audience_rules']['user_ids'] = array_keys($selected);
                        $id = DB::table('email_campaigns')->insertGetId(['name' => $rule->name.' · '.now()->format('Y-m-d H:i'), 'mode' => 'email_only',
                            'draft' => json_encode($draft, JSON_THROW_ON_ERROR), 'status' => 'draft', 'version' => 1, 'created_by' => $actor->id,
                            'automation_rule_id' => $rule->id, 'automation_rule_version' => $rule->version, 'created_at' => now(), 'updated_at' => now()]);
                        $service->review($id, $actor, 1);
                        $recipients = DB::table('campaign_recipients')->where('campaign_id', $id)->pluck('user_id');
                        foreach ($recipients as $userId) {
                            DB::table('marketing_automation_deliveries')->insert(['rule_id' => $rule->id, 'user_id' => $userId, 'campaign_id' => $id, 'trigger_key' => $selected[$userId], 'created_at' => now()]);
                        }
                        $service->start($id);
                        DB::table('marketing_automation_rules')->where('id', $rule->id)->update(['last_dispatched_at' => now()]);
                        AdminAudit::record($actor->id, 'automation.dispatch', details: ['rule_id' => $rule->id, 'campaign_id' => $id, 'recipients' => $recipients->count()]);

                        return $recipients->count();
                    });
                }, 'users.id', 'id');
            });
        });

        return $total;
    }

    public function recipientEligible(stdClass $campaign, User $user): bool
    {
        if (! ($campaign->automation_rule_id ?? null)) {
            return true;
        }
        $rule = DB::table('marketing_automation_rules')->find($campaign->automation_rule_id);
        if (! $rule || ! $rule->enabled || $rule->version !== $campaign->automation_rule_version) {
            return false;
        }
        $key = $this->triggerKey($rule->trigger, $user);

        return $key && DB::table('marketing_automation_deliveries')->where('campaign_id', $campaign->id)->where('user_id', $user->id)->where('trigger_key', $key)->exists();
    }

    public function cancelPending(int $ruleId): void
    {
        $ids = DB::table('email_campaigns')->where('automation_rule_id', $ruleId)->whereIn('status', ['draft', 'reviewed', 'queued', 'sending', 'paused'])->pluck('id');
        DB::table('campaign_recipients')->whereIn('campaign_id', $ids)->whereIn('status', ['reviewed', 'queued'])->update(['status' => 'cancelled', 'updated_at' => now()]);
        DB::table('email_campaigns')->whereIn('id', $ids)->update(['status' => 'cancelled', 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }
}
