<?php

namespace Tests\Feature;

use App\Models\User;
use App\SquadPayments;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CampaignTrackingTest extends TestCase
{
    private User $admin;

    private User $customer;

    private int $campaignId;

    private int $recipientId;

    private int $linkId;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['inertia.ssr.enabled' => false]);
        $this->admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->customer = User::factory()->create(['marketing_opt_in' => true]);
        $this->token = Str::random(64);
        $snapshot = ['subject' => 'A campaign', 'body_format' => 'blocks', 'body_blocks' => [], 'audience_rules' => ['subscription' => 'any']];
        $this->campaignId = DB::table('email_campaigns')->insertGetId(['name' => 'Tracking campaign', 'mode' => 'email_only', 'draft' => json_encode($snapshot), 'snapshot' => json_encode($snapshot), 'status' => 'completed', 'version' => 4, 'created_by' => $this->admin->id, 'approved_by' => $this->admin->id, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->recipientId = DB::table('campaign_recipients')->insertGetId(['campaign_id' => $this->campaignId, 'user_id' => $this->customer->id, 'email' => strtolower($this->customer->email),
            'token_hash' => hash('sha256', $this->token), 'token_ciphertext' => Crypt::encryptString($this->token), 'message_id' => 'provider-message-1', 'status' => 'accepted', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $url = 'https://app.cuepathlive.com/billing';
        $this->linkId = DB::table('campaign_links')->insertGetId(['campaign_id' => $this->campaignId, 'url' => $url, 'url_hash' => hash('sha256', $url)]);
    }

    public function test_pixels_record_unique_and_total_signals_and_reject_unsent_or_unknown_tokens(): void
    {
        $url = '/mail/open/'.$this->token;
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/gif')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url)->assertOk();
        $recipient = DB::table('campaign_recipients')->find($this->recipientId);
        $this->assertSame(2, $recipient->open_count);
        $this->assertNotNull($recipient->first_opened_at);
        $this->assertDatabaseCount('campaign_events', 2);
        $this->get('/mail/open/'.Str::random(64))->assertNotFound();
        DB::table('campaign_recipients')->where('id', $this->recipientId)->update(['status' => 'reviewed']);
        $this->get($url)->assertNotFound();
    }

    public function test_clicks_use_only_stored_campaign_links_and_cross_host_arrival_sets_attribution(): void
    {
        $this->actingAs($this->customer);
        $this->get('/mail/click/'.$this->token.'/'.$this->linkId.'?url=https://evil.example')->assertRedirect('https://app.cuepathlive.com/campaign-entry/'.$this->token.'/'.$this->linkId)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('https://app.cuepathlive.com/campaign-entry/'.$this->token.'/'.$this->linkId)->assertRedirect('https://app.cuepathlive.com/billing')
            ->assertSessionHas('campaign_attribution.recipient_id', $this->recipientId);
        $this->get('/mail/click/'.$this->token.'/999999')->assertNotFound();
        $this->assertSame(1, DB::table('campaign_recipients')->find($this->recipientId)->click_count);
    }

    public function test_unsubscribe_get_is_safe_and_one_click_post_suppresses_future_contact(): void
    {
        $this->get('/mail/unsubscribe/'.$this->token)->assertRedirect();
        $this->assertTrue($this->customer->fresh()->marketing_opt_in);
        $this->post('/mail/unsubscribe/'.$this->token, ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertFalse($this->customer->fresh()->marketing_opt_in);
        $this->assertDatabaseHas('email_suppressions', ['email' => strtolower($this->customer->email), 'reason' => 'unsubscribe']);
        $this->get('/mail/open/'.$this->token)->assertOk();
        $this->assertSame(0, DB::table('campaign_recipients')->find($this->recipientId)->open_count);
        $this->assertNotNull(DB::table('campaign_recipients')->find($this->recipientId)->unsubscribed_at);
        $this->post('/mail/unsubscribe/'.$this->token, [])->assertUnprocessable();
    }

    public function test_signed_provider_events_are_idempotent_and_bounces_suppress_addresses(): void
    {
        config(['campaigns.webhook_secret' => str_repeat('secret', 8)]);
        $this->event('delivered', 'event-1')->assertOk();
        $this->event('delivered', 'event-1')->assertOk();
        $this->assertDatabaseCount('campaign_events', 1);
        $this->assertDatabaseHas('campaign_recipients', ['id' => $this->recipientId, 'status' => 'delivered']);
        $this->event('hard_bounce', 'event-2')->assertOk();
        $this->assertDatabaseHas('email_suppressions', ['email' => strtolower($this->customer->email), 'reason' => 'hard_bounce']);
        $this->event('delivered', 'event-3')->assertOk();
        $this->assertDatabaseHas('campaign_recipients', ['id' => $this->recipientId, 'status' => 'bounced']);
        $this->event('complaint', 'event-4', 'bad-signature')->assertUnauthorized();
        $url = URL::signedRoute('preferences.show', ['user' => $this->customer->id], absolute: false);
        $this->post($url, ['marketing_opt_in' => true])->assertRedirect();
        $this->assertDatabaseHas('email_suppressions', ['email' => strtolower($this->customer->email), 'reason' => 'hard_bounce']);
    }

    public function test_email_only_images_are_token_gated_and_test_images_require_expiring_signatures(): void
    {
        Storage::fake('local');
        $asset = Str::uuid()->toString();
        $path = 'editorial/'.$asset.'.png';
        Storage::disk('local')->put($path, file_get_contents(base_path('tests/Fixtures/sample-logo.png')));
        DB::table('editorial_assets')->insert(['id' => $asset, 'uploaded_by' => $this->admin->id, 'path' => $path, 'content_type' => 'image/png', 'size' => 100, 'created_at' => now()]);
        $snapshot = ['subject' => 'Images', 'body_format' => 'blocks', 'body_blocks' => [['id' => Str::uuid()->toString(), 'type' => 'image', 'asset_id' => $asset, 'alt' => 'A useful illustration', 'caption' => '']]];
        DB::table('email_campaigns')->where('id', $this->campaignId)->update(['snapshot' => json_encode($snapshot)]);
        $this->get('/content-media/'.$asset)->assertNotFound();
        $this->get('/mail/media/'.$this->token.'/'.$asset)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/mail/media/'.$this->token.'/'.Str::uuid()->toString())->assertNotFound();
        $this->get('/mail/test-media/'.$asset)->assertForbidden();
        $signed = URL::temporarySignedRoute('mail.test_media', now()->addHour(), ['asset' => $asset], absolute: false);
        $this->get($signed)->assertOk();
        $this->travel(61)->minutes();
        $this->get($signed)->assertForbidden();
    }

    public function test_only_verified_live_payments_are_associated_with_campaign_clicks(): void
    {
        config(['billing.enforce' => true, 'billing.squad.environment' => 'live', 'billing.squad.secret_key' => 'live_sk_testing']);
        Http::preventStrayRequests();
        $this->actingAs($this->customer);
        $this->get('/mail/click/'.$this->token.'/'.$this->linkId)->assertRedirect();
        $this->get('https://app.cuepathlive.com/campaign-entry/'.$this->token.'/'.$this->linkId)->assertRedirect();
        Http::fake(['*/transaction/initiate' => Http::response(['data' => ['checkout_url' => 'https://pay.squadco.com/testing']])]);
        $this->post('/billing/checkout', ['interval' => 'monthly'])->assertRedirect('https://pay.squadco.com/testing');
        $payment = DB::table('billing_payments')->first();
        $this->assertSame($this->recipientId, $payment->campaign_recipient_id);
        $this->assertNull(DB::table('campaign_recipients')->find($this->recipientId)->converted_at);
        Http::fake(['*/transaction/verify/*' => Http::response(['success' => true, 'data' => ['transaction_amount' => $payment->amount, 'transaction_ref' => $payment->reference,
            'transaction_currency_id' => 'NGN', 'email' => $this->customer->email, 'transaction_status' => 'Success', 'gateway_transaction_ref' => 'gateway-123']])]);
        $this->assertTrue(app(SquadPayments::class)->confirm($payment->reference));
        $this->assertDatabaseHas('campaign_recipients', ['id' => $this->recipientId, 'conversion_payment_id' => $payment->id]);
        $this->assertTrue(app(SquadPayments::class)->confirm($payment->reference));
        $this->assertDatabaseCount('billing_payments', 1);
    }

    public function test_campaign_reports_do_not_expose_tracking_tokens_or_ciphertexts(): void
    {
        $this->actingAs($this->admin)->withSession(['admin_verification' => ['user_id' => $this->admin->id, 'version' => 0, 'verified_at' => now()->timestamp]])
            ->get('/admin/campaigns/'.$this->campaignId)->assertOk()->assertDontSee($this->token)->assertDontSee(hash('sha256', $this->token));
    }

    private function event(string $event, string $id, ?string $signature = null): TestResponse
    {
        $body = json_encode(['event_id' => $id, 'message_id' => 'provider-message-1', 'event' => $event]);
        $timestamp = (string) now()->timestamp;
        $signature ??= hash_hmac('sha256', $timestamp.'.'.$body, config('campaigns.webhook_secret'));

        return $this->call('POST', '/webhooks/campaign-events', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CAMPAIGN_TIMESTAMP' => $timestamp, 'HTTP_X_CAMPAIGN_SIGNATURE' => $signature], $body);
    }
}
