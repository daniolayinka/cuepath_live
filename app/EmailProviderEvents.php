<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use stdClass;

class EmailProviderEvents
{
    public function record(stdClass $recipient, string $event, string $key, ?string $messageId = null, ?int $linkId = null): void
    {
        DB::transaction(function () use ($recipient, $event, $key, $messageId, $linkId): void {
            if (! DB::table('campaign_events')->insertOrIgnore(['recipient_id' => $recipient->id, 'event' => $event, 'dedupe_key' => $key, 'link_id' => $linkId, 'occurred_at' => now()])) {
                return;
            }
            $current = DB::table('campaign_recipients')->where('id', $recipient->id)->lockForUpdate()->first();
            $values = ['accepted_at' => $current->accepted_at ?? now()];
            if ($messageId) {
                $values['message_id'] = $messageId;
            }
            if ($event === 'open') {
                $values += ['first_opened_at' => $current->first_opened_at ?? now(), 'last_opened_at' => now(), 'open_count' => $current->open_count + 1];
            } elseif ($event === 'click') {
                $values += ['first_clicked_at' => $current->first_clicked_at ?? now(), 'last_clicked_at' => now(), 'click_count' => $current->click_count + 1];
            } elseif ($event === 'delivered') {
                $values += ['status' => in_array($current->status, ['bounced', 'complained'], true) ? $current->status : 'delivered', 'delivered_at' => $current->delivered_at ?? now()];
            } elseif (in_array($event, ['hard_bounce', 'complaint'], true)) {
                $values += ['status' => $event === 'complaint' ? 'complained' : 'bounced', 'reason' => 'Confirmed mail-provider event: '.$event];
                DB::table('email_suppressions')->updateOrInsert(['email' => $current->email], ['reason' => $event, 'created_at' => now()]);
            } elseif ($event === 'soft_bounce') {
                $values['reason'] = 'Provider reported a temporary delivery failure. No application retry has been sent.';
            } elseif ($event === 'unsubscribed') {
                $user = User::find($current->user_id);
                if ($user) {
                    app(CampaignService::class)->unsubscribe($user, $current->id);
                }
            }
            DB::table('campaign_recipients')->where('id', $current->id)->update($values);
        });
    }
}
