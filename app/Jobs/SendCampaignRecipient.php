<?php

namespace App\Jobs;

use App\CampaignAudience;
use App\CampaignService;
use App\Mail\CampaignMessage;
use App\MarketingAutomations;
use App\Models\User;
use App\StaffAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SendCampaignRecipient implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $recipientId) {}

    public function handle(CampaignService $service, CampaignAudience $audience): void
    {
        Cache::lock('campaign-recipient:'.$this->recipientId, 120)->block(5, function () use ($service, $audience): void {
            $recipient = DB::table('campaign_recipients')->find($this->recipientId);
            if (! $recipient || $recipient->status !== 'queued') {
                return;
            }
            Cache::lock('marketing-contact:'.hash('sha256', $recipient->email), 120)->block(5, function () use ($service, $audience, $recipient): void {
                $campaign = DB::table('email_campaigns')->find($recipient->campaign_id);
                if (! $campaign || ! in_array($campaign->status, ['queued', 'sending'], true)) {
                    return;
                }
                $actor = User::find($campaign->approved_by);
                if (! $actor || ! StaffAccess::allows($actor, 'admin.send_campaigns')) {
                    $service->pause($campaign->id, 'The sending administrator no longer has permission.');

                    return;
                }
                $snapshot = $service->decode($campaign->snapshot);
                try {
                    $service->validateSource($campaign);
                    $service->validateContent($snapshot);
                } catch (ValidationException) {
                    $service->pause($campaign->id, 'The linked blog or an image is unavailable.');

                    return;
                }
                $user = $audience->query($snapshot['audience_rules'], includePending: false)->where('users.id', $recipient->user_id)->first();
                if (! $user || Str::lower(trim($user->email)) !== $recipient->email || ! app(MarketingAutomations::class)->recipientEligible($campaign, $user)) {
                    DB::table('campaign_recipients')->where('id', $recipient->id)->update(['status' => 'skipped', 'reason' => 'No longer eligible: account, consent, suppression, cooldown or audience changed.', 'updated_at' => now()]);
                    $service->finish($campaign->id);

                    return;
                }
                $claimed = DB::transaction(function () use ($campaign, $recipient): bool {
                    $currentCampaign = DB::table('email_campaigns')->where('id', $campaign->id)->lockForUpdate()->first();
                    $currentRecipient = DB::table('campaign_recipients')->where('id', $recipient->id)->lockForUpdate()->first();
                    if (! in_array($currentCampaign->status, ['queued', 'sending'], true) || $currentRecipient->status !== 'queued') {
                        return false;
                    }
                    DB::table('campaign_recipients')->where('id', $recipient->id)->update(['status' => 'sending', 'updated_at' => now()]);
                    DB::table('email_campaigns')->where('id', $campaign->id)->where('status', 'queued')->update(['status' => 'sending']);

                    return true;
                });
                if (! $claimed) {
                    return;
                }
                try {
                    $sent = Mail::mailer(config('campaigns.mailer') ?: config('mail.default'))->to($recipient->email)->send(new CampaignMessage($service->messageData($snapshot, $recipient)));
                    $messageId = $sent?->getMessageId();
                    DB::table('campaign_recipients')->where('id', $recipient->id)->where('status', 'sending')->update(['status' => 'accepted', 'accepted_at' => now(), 'message_id' => $messageId, 'updated_at' => now()]);
                } catch (Throwable) {
                    DB::table('campaign_recipients')->where('id', $recipient->id)->where('status', 'sending')->update(['status' => 'outcome_unknown', 'failed_at' => now(), 'reason' => 'Transport failed or interrupted; acceptance and delivery need review. No automatic retry.', 'updated_at' => now()]);
                }
                $service->finish($campaign->id);
            });
        });
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('campaign_recipients')->where('id', $this->recipientId)->where('status', 'sending')->update(['status' => 'outcome_unknown', 'failed_at' => now(), 'reason' => 'Worker stopped during transmission. Review the outcome before contacting again.', 'updated_at' => now()]);
        $recipient = DB::table('campaign_recipients')->find($this->recipientId);
        if ($recipient) {
            app(CampaignService::class)->finish($recipient->campaign_id);
        }
    }
}
