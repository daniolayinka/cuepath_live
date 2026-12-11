<?php

namespace App\Http\Controllers;

use App\CampaignService;
use App\EmailProviderEvents;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ElasticEmailWebhookController extends Controller
{
    public function __invoke(Request $request, EmailProviderEvents $events): Response
    {
        $secret = config('services.elastic_email.webhook_secret');
        abort_unless(is_string($secret) && strlen($secret) >= 32, 401);
        abort_if(strlen($request->getContent()) > 65536, 413);
        $timestamp = $request->header('X-ElasticEmail-Timestamp', '');
        $webhookId = $request->header('X-ElasticEmail-Webhook-Id', '');
        $expectedId = config('services.elastic_email.webhook_id');
        abort_unless(ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= 300 && (! $expectedId || hash_equals($expectedId, $webhookId)), 401);
        $content = $timestamp."\n".$request->method()."\n".$request->getRequestUri()."\n".$request->getContent();
        $expected = hash_hmac('sha256', $content, $secret);
        $valid = false;
        foreach (explode(',', $request->header('X-ElasticEmail-Signature', '')) as $signature) {
            $signature = trim($signature);
            if (preg_match('/^v1=([a-f0-9]{64})$/', $signature, $matches) && hash_equals($expected, $matches[1])) {
                $valid = true;
            }
        }
        abort_unless($valid, 401);
        $data = $request->validate(['target' => ['nullable', 'string', 'max:2048'], 'status' => ['required', 'string', 'max:40'], 'category' => ['nullable', 'string', 'max:100'], 'postback' => ['nullable', 'string', 'max:200'],
            'messageid' => ['nullable', 'string', 'max:255'], 'transaction' => ['nullable', 'string', 'max:255'], 'to' => ['nullable', 'email', 'max:255'], 'date' => ['nullable', 'string', 'max:100']]);
        $event = match ($data['status']) {
            'Opened' => 'open', 'Clicked' => 'click', 'Sent' => 'delivered', 'AbuseReport' => 'complaint', 'Unsubscribed' => 'unsubscribed',
            'Error' => in_array($data['category'] ?? '', ['NoMailbox'], true) ? 'hard_bounce' : 'soft_bounce', default => null,
        };
        if (! $event) {
            return $this->acknowledge();
        }
        $query = DB::table('campaign_recipients');
        if (! empty($data['postback']) && preg_match('/^[a-zA-Z0-9]{64}$/', $data['postback'])) {
            $query->where('token_hash', hash('sha256', $data['postback']));
        } elseif (! empty($data['messageid'])) {
            $query->where('message_id', $data['messageid']);
        } else {
            return $this->acknowledge();
        }
        $recipient = $query->first();
        if (! $recipient || ! in_array($recipient->status, CampaignService::ATTEMPTED, true) || empty($data['to']) || Str::lower(trim($data['to'])) !== $recipient->email) {
            return $this->acknowledge();
        }
        $linkId = null;
        if (in_array($event, ['open', 'click'], true)) {
            $campaign = DB::table('email_campaigns')->find($recipient->campaign_id);
            $snapshot = app(CampaignService::class)->decode($campaign->snapshot);
            if (($snapshot['tracking_source'] ?? 'cuepath') !== 'elastic_email' || $recipient->unsubscribed_at || ! User::whereKey($recipient->user_id)->where('marketing_opt_in', true)->exists()) {
                return $this->acknowledge();
            }
            if ($event === 'click' && ! empty($data['target'])) {
                $token = Crypt::decryptString($recipient->token_ciphertext);
                foreach (DB::table('campaign_links')->where('campaign_id', $recipient->campaign_id)->get() as $link) {
                    $arrival = rtrim(config('customer.app_url'), '/').route('mail.arrival', ['token' => $token, 'link' => $link->id], false);
                    if (in_array($data['target'], [$link->url, $arrival], true)) {
                        $linkId = $link->id;
                        break;
                    }
                }
            }
        }
        if ($event === 'click' && $linkId === null) {
            return $this->acknowledge();
        }
        $identity = array_intersect_key($data, array_flip(['status', 'messageid', 'transaction', 'date', 'category', 'postback', 'target']));
        ksort($identity);
        $key = hash('sha256', 'elastic:'.$webhookId.':'.json_encode($identity, JSON_THROW_ON_ERROR));
        $events->record($recipient, $event, $key, $data['messageid'] ?? null, $linkId);

        return $this->acknowledge();
    }

    private function acknowledge(): Response
    {
        return response('Accepted', 200, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
