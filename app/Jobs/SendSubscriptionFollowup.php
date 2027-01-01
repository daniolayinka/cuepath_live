<?php

namespace App\Jobs;

use App\AdminAudit;
use App\CustomerJourney;
use App\Models\User;
use App\Notifications\SubscriptionFollowup;
use App\StaffAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class SendSubscriptionFollowup implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $followupId)
    {
        $this->onConnection(config('campaigns.queue_connection'));
        $this->onQueue(config('campaigns.queue'));
    }

    public function handle(CustomerJourney $journey): void
    {
        Cache::lock('subscription-followup:'.$this->followupId, 120)->block(5, function () use ($journey): void {
            $message = DB::table('subscription_followups')->find($this->followupId);
            if (! $message || $message->status !== 'queued') {
                return;
            }
            $user = User::find($message->user_id);
            Cache::lock('marketing-contact:'.hash('sha256', Str::lower($user?->email ?? 'missing')), 120)->block(5, function () use ($journey, $message, $user): void {
                $user = User::find($message->user_id);
                $actor = User::find($message->queued_by ?? $message->created_by);
                $lastActivity = DB::table('customer_journey_events')->where('user_id', $message->user_id)->max('occurred_at');
                $otherQueued = DB::table('subscription_followups')->where('user_id', $message->user_id)->where('id', '!=', $message->id)
                    ->where(fn ($query) => $query->whereIn('status', ['queued', 'sending'])->orWhere('accepted_at', '>', now()->subDays(3)))->exists();
                $suppressed = DB::table('email_suppressions')->where('email', $message ? Str::lower($user?->email ?? '') : '')->exists()
                    || DB::table('campaign_recipients')->where('user_id', $message->user_id)->where('accepted_at', '>', now()->subDays(3))->exists();
                if (! $actor || ! StaffAccess::allows($actor, 'admin.send_campaigns') || ($lastActivity && $lastActivity > now()->subDay()->toDateTimeString()) || ! $user || ! $user->is_active || ! $user->hasVerifiedEmail() || ! $user->isOwner() || $user->staff_role || ! $user->marketing_opt_in || $journey->stage($user) === 'active_access' || $otherQueued || $suppressed) {
                    DB::table('subscription_followups')->where('id', $message->id)->update(['status' => 'cancelled', 'updated_at' => now()]);

                    return;
                }
                $claimed = DB::transaction(function () use ($message): bool {
                    $current = DB::table('subscription_followups')->where('id', $message->id)->lockForUpdate()->first();
                    if ($current->status !== 'queued') {
                        return false;
                    }
                    DB::table('subscription_followups')->where('id', $message->id)->update(['status' => 'sending', 'updated_at' => now()]);

                    return true;
                });
                if (! $claimed) {
                    return;
                }
                $base = rtrim(config('customer.app_url'), '/');
                $preferences = $base.URL::signedRoute('preferences.show', ['user' => $user->id], absolute: false);
                $body = str_replace(['{{name}}', '{{subscription_url}}'], [$user->name, $base.'/billing'], $message->body);
                try {
                    $user->notify(new SubscriptionFollowup($message->subject, $body, $base.'/billing', $preferences));
                    DB::table('subscription_followups')->where('id', $message->id)->update(['status' => 'accepted', 'accepted_at' => now(), 'updated_at' => now()]);
                    $journey->record('followup_accepted', $user);
                    AdminAudit::record($message->created_by, 'marketing.followup.accepted', $user->id, details: ['followup_id' => $message->id]);
                } catch (\Throwable $exception) {
                    DB::table('subscription_followups')->where('id', $message->id)->update(['status' => 'failed', 'failed_at' => now(), 'updated_at' => now()]);
                    AdminAudit::record($message->created_by, 'marketing.followup.failed', $user->id, result: 'failed', details: ['followup_id' => $message->id]);
                    throw $exception;
                }
            });
        });
    }
}
