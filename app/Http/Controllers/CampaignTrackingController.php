<?php

namespace App\Http\Controllers;

use App\CampaignService;
use App\EmailProviderEvents;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignTrackingController extends Controller
{
    public function open(string $token): Response
    {
        $recipient = $this->recipient($token);
        if ($this->trackingAllowed($recipient) && ! $this->providerTracked($recipient)) {
            DB::transaction(function () use ($recipient): void {
                $record = DB::table('campaign_recipients')->where('id', $recipient->id)->lockForUpdate()->first();
                DB::table('campaign_recipients')->where('id', $record->id)->update(['first_opened_at' => $record->first_opened_at ?? now(), 'last_opened_at' => now(), 'open_count' => $record->open_count + 1]);
                DB::table('campaign_events')->insert(['recipient_id' => $record->id, 'event' => 'open', 'occurred_at' => now()]);
            });
        }

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200, $this->headers() + ['Content-Type' => 'image/gif']);
    }

    public function click(string $token, int $link, CampaignService $service): RedirectResponse
    {
        $recipient = $this->recipient($token);
        $record = DB::table('campaign_links')->where('id', $link)->where('campaign_id', $recipient->campaign_id)->first();
        abort_unless($record && $service->linkUrl($record->url), 404);
        if ($this->trackingAllowed($recipient) && ! $this->providerTracked($recipient)) {
            DB::transaction(function () use ($recipient, $record): void {
                $locked = DB::table('campaign_recipients')->where('id', $recipient->id)->lockForUpdate()->first();
                DB::table('campaign_recipients')->where('id', $locked->id)->update(['first_clicked_at' => $locked->first_clicked_at ?? now(), 'last_clicked_at' => now(), 'click_count' => $locked->click_count + 1]);
                DB::table('campaign_events')->insert(['recipient_id' => $locked->id, 'event' => 'click', 'link_id' => $record->id, 'occurred_at' => now()]);
            });
        }

        return redirect()->away(rtrim(config('customer.app_url'), '/').route('mail.arrival', ['token' => $token, 'link' => $link], false))->withHeaders($this->headers());
    }

    public function arrival(Request $request, string $token, int $link, CampaignService $service): RedirectResponse
    {
        $recipient = $this->recipient($token);
        $record = DB::table('campaign_links')->where('id', $link)->where('campaign_id', $recipient->campaign_id)->first();
        abort_unless($record && $service->linkUrl($record->url), 404);
        if ($this->trackingAllowed($recipient) && ($recipient->last_clicked_at || $this->providerTracked($recipient)) && (! $request->user() || $request->user()->id === $recipient->user_id)) {
            if ($this->providerTracked($recipient)) {
                DB::table('campaign_recipients')->where('id', $recipient->id)->update(['first_clicked_at' => $recipient->first_clicked_at ?? now(), 'last_clicked_at' => now()]);
            }
            $request->session()->put('campaign_attribution', ['recipient_id' => $recipient->id, 'expires_at' => now()->addDays(config('campaigns.attribution_days'))->timestamp]);
        }

        return redirect()->away($record->url)->withHeaders($this->headers());
    }

    public function media(string $token, string $asset, CampaignService $service): StreamedResponse
    {
        $recipient = $this->recipient($token);
        $campaign = DB::table('email_campaigns')->find($recipient->campaign_id);
        abort_unless(in_array($asset, $service->assetIds($service->decode($campaign->snapshot)), true), 404);

        return $this->image($asset);
    }

    public function testMedia(string $asset): StreamedResponse
    {
        return $this->image($asset);
    }

    public function unsubscribe(Request $request, string $token, CampaignService $service): RedirectResponse|Response
    {
        $recipient = $this->recipient($token);
        $user = User::findOrFail($recipient->user_id);
        if ($request->isMethod('POST')) {
            abort_unless($request->input('List-Unsubscribe') === 'One-Click', 422);
            $service->unsubscribe($user, $recipient->id);

            return response('Unsubscribed', 200, $this->headers());
        }

        return redirect()->away(rtrim(config('customer.app_url'), '/').URL::signedRoute('preferences.show', ['user' => $user->id, 'recipient' => $recipient->id], absolute: false))->withHeaders($this->headers());
    }

    public function webhook(Request $request): Response
    {
        $secret = config('campaigns.webhook_secret');
        abort_unless(is_string($secret) && strlen($secret) >= 32, 503);
        abort_if(strlen($request->getContent()) > 65536, 413);
        $timestamp = $request->header('X-Campaign-Timestamp', '');
        $signature = $request->header('X-Campaign-Signature', '');
        abort_unless(ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= 300 && preg_match('/^[a-f0-9]{64}$/', $signature)
            && hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), $signature), 401);
        $data = $request->validate(['event_id' => ['required', 'string', 'max:200'], 'message_id' => ['required', 'string', 'max:255'],
            'event' => ['required', Rule::in(['delivered', 'hard_bounce', 'complaint'])]]);
        $recipient = DB::table('campaign_recipients')->where('message_id', $data['message_id'])->first();
        abort_unless($recipient, 404);
        app(EmailProviderEvents::class)->record($recipient, $data['event'], hash('sha256', $data['message_id'].':'.$data['event_id']));

        return response('Recorded', 200, $this->headers());
    }

    private function recipient(string $token): stdClass
    {
        $recipient = DB::table('campaign_recipients')->where('token_hash', hash('sha256', $token))->first();
        abort_unless($recipient && in_array($recipient->status, CampaignService::ATTEMPTED, true), 404);

        return $recipient;
    }

    private function providerTracked(stdClass $recipient): bool
    {
        $campaign = DB::table('email_campaigns')->find($recipient->campaign_id);

        return (app(CampaignService::class)->decode($campaign->snapshot)['tracking_source'] ?? 'cuepath') === 'elastic_email';
    }

    private function trackingAllowed(stdClass $recipient): bool
    {
        return ! $recipient->unsubscribed_at && User::whereKey($recipient->user_id)->where('marketing_opt_in', true)->exists();
    }

    private function image(string $asset): StreamedResponse
    {
        $record = DB::table('editorial_assets')->find($asset);
        abort_unless($record && Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->response($record->path, null, $this->headers() + ['Content-Type' => $record->content_type]);
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];
    }
}
