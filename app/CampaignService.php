<?php

namespace App;

use App\Jobs\SendCampaignRecipient;
use App\Models\User;
use DOMDocument;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class CampaignService
{
    public const ATTEMPTED = ['sending', 'accepted', 'delivered', 'failed', 'outcome_unknown', 'bounced', 'complained'];

    public function trackingSource(): string
    {
        $mailer = config('campaigns.mailer') ?: config('mail.default');

        return config('mail.mailers.'.$mailer.'.transport') === 'elastic_email_api' ? 'elastic_email' : 'cuepath';
    }

    public function checkVersion(stdClass $campaign, int $version): void
    {
        if ((int) $campaign->version !== $version) {
            throw ValidationException::withMessages(['version' => 'This campaign changed in another session. Reload before continuing.']);
        }
    }

    /** @return array<string, mixed> */
    public function decode(?string $value): array
    {
        return app(PublicContent::class)->decode($value);
    }

    /** @param array<string, mixed> $data */
    public function validateContent(array $data): void
    {
        foreach ($data['body_blocks'] ?? [] as $index => $block) {
            if ($block['type'] === 'image') {
                $asset = DB::table('editorial_assets')->find($block['asset_id']);
                if (! $asset || ! Storage::disk('local')->exists($asset->path)) {
                    throw ValidationException::withMessages(['body_blocks.'.$index.'.asset_id' => 'This editorial image is unavailable. Upload it again.']);
                }
            } elseif ($block['type'] === 'embed') {
                app(ArticleBody::class)->embed($block['embed_code'], 'body_blocks.'.$index.'.embed_code');
            }
        }
    }

    public function validateSource(stdClass $campaign): ?stdClass
    {
        if (! $campaign->source_entry_id) {
            return null;
        }
        $post = app(PublicContent::class)->published('post')->where('id', $campaign->source_entry_id)->first();
        if (! $post) {
            throw ValidationException::withMessages(['source_entry_id' => 'Publish the linked blog before reviewing or sending this campaign.']);
        }

        return $post;
    }

    public function review(int $id, User $actor, int $version): void
    {
        DB::transaction(function () use ($id, $actor, $version): void {
            $campaign = DB::table('email_campaigns')->where('id', $id)->lockForUpdate()->first();
            abort_unless($campaign, 404);
            $this->checkVersion($campaign, $version);
            $this->editable($campaign);
            $draft = $this->decode($campaign->draft);
            abort_unless(StaffAccess::allows($actor, 'admin.send_campaigns'), 403);
            $this->validateContent($draft);
            $post = $this->validateSource($campaign);
            $snapshot = [...$draft, 'reviewer_id' => $actor->id, 'tracking_source' => $this->trackingSource(), 'name' => $campaign->name, 'mode' => $campaign->mode,
                'blog_url' => $post ? rtrim(config('customer.public_url'), '/').'/blog/'.$post->published_slug : null];
            $query = app(CampaignAudience::class)->query($snapshot['audience_rules']);
            $count = (clone $query)->count('users.id');
            if ($count < 1 || $count > config('campaigns.max_recipients')) {
                throw ValidationException::withMessages(['audience_rules' => $count < 1 ? 'No eligible recipients match this audience. Check consent, verification, filters and the contact cooldown.' : 'Narrow this audience to at most '.config('campaigns.max_recipients').' recipients.']);
            }
            abort_unless($this->reviewerIsIndependentWhenRequired($campaign, $draft, $actor), 403, 'Another manager must review this full-list campaign.');
            DB::table('campaign_recipients')->where('campaign_id', $id)->delete();
            DB::table('campaign_links')->where('campaign_id', $id)->delete();
            $emails = [];
            $query->orderBy('users.id')->chunkById(100, function ($users) use ($id, &$emails): void {
                foreach ($users as $user) {
                    $email = Str::lower(trim($user->email));
                    if (isset($emails[$email])) {
                        continue;
                    }
                    $emails[$email] = true;
                    $token = Str::random(64);
                    DB::table('campaign_recipients')->insert(['campaign_id' => $id, 'user_id' => $user->id, 'email' => $email,
                        'status' => 'reviewed', 'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token), 'created_at' => now(), 'updated_at' => now()]);
                }
            }, 'users.id', 'id');
            $body = $this->body($snapshot);
            foreach ($this->links($body) as $url) {
                DB::table('campaign_links')->insert(['campaign_id' => $id, 'url' => $url, 'url_hash' => hash('sha256', $url)]);
            }
            DB::table('email_campaigns')->where('id', $id)->update(['snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'status' => 'reviewed', 'approved_by' => $actor->id, 'reviewed_at' => now(), 'scheduled_at' => null, 'pause_reason' => null,
                'version' => $campaign->version + 1, 'updated_at' => now()]);
            AdminAudit::record($actor->id, 'campaign.review', details: ['campaign_id' => $id, 'recipients' => count($emails)]);
        });
    }

    /** @param array<string, mixed> $draft */
    public function reviewerIsIndependentWhenRequired(stdClass $campaign, array $draft, User $actor): bool
    {
        return ! $this->requiresIndependentReview($draft)
            || ! in_array((int) $actor->id, [(int) $campaign->created_by, (int) $campaign->last_edited_by], true);
    }

    public function hasCurrentApproval(stdClass $campaign): bool
    {
        $reviewer = User::find($campaign->approved_by);
        if (! $reviewer || ! StaffAccess::allows($reviewer, 'admin.send_campaigns')) {
            return false;
        }

        $snapshot = $this->decode($campaign->snapshot);

        return ! $this->requiresIndependentReview($snapshot)
            || ((int) ($snapshot['reviewer_id'] ?? 0) === (int) $reviewer->id && $this->reviewerIsIndependentWhenRequired($campaign, $snapshot, $reviewer));
    }

    private function requiresIndependentReview(array $draft): bool
    {
        $defaults = app(CampaignAudience::class)->defaults();
        $rules = array_replace($defaults, $draft['audience_rules'] ?? []);

        return $rules['subscription'] === 'any' && $rules['activity'] === 'any' && $rules['engagement'] === 'any'
            && ! $rules['tags_any'] && ! $rules['plan_slugs'] && ! $rules['user_ids'];
    }

    public function editable(stdClass $campaign): void
    {
        if (! in_array($campaign->status, ['draft', 'reviewed', 'scheduled'], true) || $campaign->started_at) {
            throw ValidationException::withMessages(['campaign' => 'This campaign has started. Duplicate it to create another version.']);
        }
    }

    public function start(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $campaign = DB::table('email_campaigns')->where('id', $id)->lockForUpdate()->first();
            if (! $campaign || ! in_array($campaign->status, ['reviewed', 'scheduled', 'paused'], true)) {
                return;
            }
            if ($campaign->status === 'scheduled' && $campaign->scheduled_at > now()->toDateTimeString()) {
                return;
            }
            if (! $this->hasCurrentApproval($campaign)) {
                $this->pause($campaign->id, 'A current authorised review of this campaign is required.');

                return;
            }
            try {
                $this->validateSource($campaign);
                $this->validateContent($this->decode($campaign->snapshot));
            } catch (ValidationException) {
                $this->pause($id, 'The linked blog or an editorial image is unavailable. Review before resuming.');

                return;
            }
            DB::table('email_campaigns')->where('id', $id)->update(['status' => 'queued', 'started_at' => $campaign->started_at ?? now(), 'scheduled_at' => null, 'pause_reason' => null, 'version' => $campaign->version + 1, 'updated_at' => now()]);
            DB::table('campaign_recipients')->where('campaign_id', $id)->where('status', 'reviewed')->update(['status' => 'queued', 'updated_at' => now()]);
            DB::table('campaign_recipients')->where('campaign_id', $id)->where('status', 'queued')->orderBy('id')->chunkById(100, function ($recipients): void {
                foreach ($recipients as $recipient) {
                    SendCampaignRecipient::dispatch($recipient->id)->onConnection(config('campaigns.queue_connection'))->onQueue(config('campaigns.queue'))->afterCommit();
                }
            });
            $this->finish($id);
            AdminAudit::record((int) $campaign->approved_by, 'campaign.queued', details: ['campaign_id' => $id]);
        });
    }

    public function pause(int $id, string $reason): void
    {
        DB::table('email_campaigns')->where('id', $id)->whereNotIn('status', ['completed', 'cancelled'])->update(['status' => 'paused', 'pause_reason' => $reason, 'updated_at' => now()]);
    }

    public function finish(int $id): void
    {
        $pending = DB::table('campaign_recipients')->where('campaign_id', $id)->whereIn('status', ['reviewed', 'queued', 'sending'])->exists();
        if (! $pending) {
            DB::table('email_campaigns')->where('id', $id)->whereIn('status', ['queued', 'sending'])->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @param array<string, mixed> $snapshot */
    public function body(array $snapshot): string
    {
        $html = app(ArticleBody::class)->render($snapshot, true);
        $document = $this->document($html);
        foreach (iterator_to_array($document->getElementsByTagName('iframe')) as $iframe) {
            $link = $document->createElement('a', 'View '.($iframe->getAttribute('title') ?: 'interactive content'));
            $link->setAttribute('href', $snapshot['blog_url'] ?? $iframe->getAttribute('src'));
            $iframe->parentNode->replaceChild($link, $iframe);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $html = '';
        foreach ($body->childNodes as $node) {
            $html .= $document->saveHTML($node);
        }
        if (! empty($snapshot['blog_url'])) {
            $html .= '<p><a href="'.e($snapshot['blog_url']).'">Read the full article on CuePath</a></p>';
        }

        return $html;
    }

    /** @param array<string, mixed> $snapshot @return array<int, string> */
    public function assetIds(array $snapshot): array
    {
        return array_values(array_filter(array_column(array_filter($snapshot['body_blocks'] ?? [], fn (array $block): bool => $block['type'] === 'image'), 'asset_id')));
    }

    /** @param array<string, mixed> $snapshot @return array<string, mixed> */
    public function messageData(array $snapshot, ?stdClass $recipient = null, bool $test = false): array
    {
        $html = $this->body($snapshot);
        if ($recipient) {
            $name = User::find($recipient->user_id)?->name ?? 'there';
            $html = str_replace('{{name}}', e($name), $html);
        }
        $document = $this->document($html);
        $providerTracking = ($snapshot['tracking_source'] ?? 'cuepath') === 'elastic_email';
        $token = $recipient ? Crypt::decryptString($recipient->token_ciphertext) : null;
        $public = rtrim(config('customer.public_url'), '/');
        foreach ($document->getElementsByTagName('img') as $image) {
            $id = basename(parse_url($image->getAttribute('src'), PHP_URL_PATH) ?? '');
            if ($token) {
                $image->setAttribute('src', $public.route('mail.media', ['token' => $token, 'asset' => $id], false));
            } elseif ($test) {
                $image->setAttribute('src', $public.URL::temporarySignedRoute('mail.test_media', now()->addHour(), ['asset' => $id], absolute: false));
            }
            $image->setAttribute('style', 'max-width:100%;height:auto;border-radius:8px;');
        }
        if ($token) {
            $links = DB::table('campaign_links')->where('campaign_id', $recipient->campaign_id)->get()->keyBy('url_hash');
            foreach ($document->getElementsByTagName('a') as $link) {
                $url = $this->linkUrl($link->getAttribute('href'));
                $record = $url ? $links->get(hash('sha256', $url)) : null;
                if ($record) {
                    $link->setAttribute('href', ($providerTracking ? rtrim(config('customer.app_url'), '/') : $public).route($providerTracking ? 'mail.arrival' : 'mail.click', ['token' => $token, 'link' => $record->id], false));
                }
            }
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $html = '';
        foreach ($body->childNodes as $node) {
            $html .= $document->saveHTML($node);
        }
        $preferences = $recipient ? rtrim(config('customer.app_url'), '/').URL::signedRoute('preferences.show', ['user' => $recipient->user_id, 'recipient' => $recipient->id], absolute: false) : null;

        return ['subjectLine' => ($test ? '[TEST] ' : '').$snapshot['subject'], 'preheader' => $snapshot['preheader'] ?? '', 'bodyHtml' => $html,
            'preferencesUrl' => $preferences, 'openUrl' => $token && ! $providerTracking ? $public.route('mail.open', ['token' => $token], false) : null,
            'unsubscribeUrl' => $token ? $public.route('mail.unsubscribe', ['token' => $token], false) : null,
            'trackingSource' => $providerTracking ? 'elastic_email' : 'cuepath', 'providerPostback' => $token, 'isPreview' => ! $recipient, 'testMessage' => $test];
    }

    /** @return array<int, string> */
    private function links(string $html): array
    {
        $urls = [];
        foreach ($this->document($html)->getElementsByTagName('a') as $link) {
            $url = $this->linkUrl($link->getAttribute('href'));
            if ($url) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    public function linkUrl(string $url): ?string
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = rtrim(config('customer.public_url'), '/').$url;
        }
        $parts = parse_url($url);

        return is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! preg_match('/[\x00-\x20]/', $url) ? $url : null;
    }

    private function document(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function unsubscribe(User $user, ?int $recipientId = null): void
    {
        DB::transaction(function () use ($user, $recipientId): void {
            $user->marketing_opt_in = false;
            $user->marketing_opt_in_at = null;
            $user->save();
            $email = Str::lower(trim($user->email));
            DB::table('email_suppressions')->insertOrIgnore(['email' => $email, 'reason' => 'unsubscribe', 'created_at' => now()]);
            DB::table('campaign_recipients')->where('email', $email)->whereIn('status', ['reviewed', 'queued'])->update(['status' => 'skipped', 'reason' => 'Unsubscribed', 'updated_at' => now()]);
            DB::table('subscription_followups')->where('user_id', $user->id)->whereIn('status', ['draft', 'queued'])->update(['status' => 'cancelled', 'updated_at' => now()]);
            if ($recipientId) {
                DB::table('campaign_recipients')->where('id', $recipientId)->where('user_id', $user->id)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);
            }
        });
    }
}
