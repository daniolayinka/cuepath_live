<?php

namespace Tests\Feature;

use App\CampaignAudience;
use App\CampaignService;
use App\Jobs\SendCampaignRecipient;
use App\Mail\CampaignMessage;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ElasticEmailApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['services.elastic_email.api_key' => 'test-api-key', 'campaigns.mailer' => 'elastic_email', 'mail.from.address' => 'hello@cuepathlive.com']);
        Http::preventStrayRequests();
    }

    public function test_api_mailer_sends_tracking_metadata_and_records_the_provider_message_id(): void
    {
        Http::fake(['api.elasticemail.com/*' => Http::response(['MessageID' => 'elastic-123', 'TransactionID' => 'transaction-456'])]);
        $token = str_repeat('a', 64);
        $mail = new CampaignMessage(['subjectLine' => 'An API campaign', 'preheader' => 'Preview', 'bodyHtml' => '<p>Hello from CuePath</p>', 'preferencesUrl' => null,
            'openUrl' => null, 'unsubscribeUrl' => 'https://cuepathlive.com/mail/unsubscribe/'.$token, 'isPreview' => false, 'testMessage' => false, 'providerPostback' => $token, 'trackingSource' => 'elastic_email']);
        $sent = Mail::mailer('elastic_email')->to('customer@example.test')->send($mail);
        $this->assertSame('elastic-123', $sent->getMessageId());
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.elasticemail.com/v4/emails/transactional'
            && $request->hasHeader('X-ElasticEmail-ApiKey', 'test-api-key') && $request->hasHeader('Idempotency-Key', hash('sha256', 'cuepath:'.$token))
            && $request['Content']['Postback'] === $token && $request['Options']['TrackClicks'] === true && $request['Options']['TrackOpens'] === true
            && $request['Recipients']['To'] === ['customer@example.test']);
        Http::assertSentCount(1);
        $this->assertSame('elastic_email', app(CampaignService::class)->trackingSource());
    }

    public function test_reviewed_campaign_uses_provider_tracking_and_keeps_checkout_attribution_before_the_webhook_arrives(): void
    {
        $admin = User::factory()->create(['staff_role' => 'administrator']);
        $customer = User::factory()->create(['marketing_opt_in' => true]);
        Queue::fake();
        Http::fake(['api.elasticemail.com/*' => Http::response(['MessageID' => 'campaign-api-id'])]);
        $this->actingAs($admin)->withSession(['admin_verification' => ['user_id' => $admin->id, 'version' => 0, 'verified_at' => now()->timestamp]]);
        $this->post('/admin/campaigns', ['name' => 'API workflow', 'mode' => 'email_only', 'subject' => 'Renew your workspace', 'preheader' => '', 'body_format' => 'blocks',
            'body_blocks' => [['id' => (string) Str::uuid(), 'type' => 'paragraph', 'html' => '<a href="https://app.cuepathlive.com/billing">Renew</a>']],
            'audience_rules' => app(CampaignAudience::class)->defaults()])->assertRedirect();
        $campaign = DB::table('email_campaigns')->first();
        $service = app(CampaignService::class);
        $service->review($campaign->id, User::factory()->create(['staff_role' => 'marketing_manager']), 1);
        $campaign = DB::table('email_campaigns')->first();
        $snapshot = $service->decode($campaign->snapshot);
        $this->assertSame('elastic_email', $snapshot['tracking_source']);
        $recipient = DB::table('campaign_recipients')->first();
        $message = $service->messageData($snapshot, $recipient);
        $this->assertNull($message['openUrl']);
        $this->assertStringContainsString('/campaign-entry/', $message['bodyHtml']);
        $this->assertStringNotContainsString('/mail/click/', $message['bodyHtml']);
        $service->start($campaign->id);
        (new SendCampaignRecipient($recipient->id))->handle($service, app(CampaignAudience::class));
        $this->assertDatabaseHas('campaign_recipients', ['id' => $recipient->id, 'message_id' => 'campaign-api-id', 'status' => 'accepted']);
        $token = Crypt::decryptString($recipient->token_ciphertext);
        $link = DB::table('campaign_links')->first();
        $this->actingAs($customer)->get('/campaign-entry/'.$token.'/'.$link->id)->assertRedirect($link->url)->assertSessionHas('campaign_attribution.recipient_id', $recipient->id);
        $recipient = DB::table('campaign_recipients')->first();
        $this->assertNotNull($recipient->last_clicked_at);
        $this->assertSame(0, (int) $recipient->click_count);
    }

    public function test_preview_test_messages_do_not_enable_provider_engagement_tracking(): void
    {
        Http::fake(['api.elasticemail.com/*' => Http::response(['MessageID' => 'test-message'])]);
        Mail::mailer('elastic_email')->to('staff@example.test')->send(new CampaignMessage(['subjectLine' => '[TEST] Preview', 'preheader' => '', 'bodyHtml' => '<p>Test body</p>',
            'preferencesUrl' => null, 'openUrl' => null, 'unsubscribeUrl' => null, 'isPreview' => true, 'testMessage' => true]));
        Http::assertSent(fn ($request): bool => $request['Options']['TrackOpens'] === false && $request['Options']['TrackClicks'] === false && ! isset($request['Content']['Postback']));
    }

    public function test_missing_api_key_fails_without_making_an_http_request(): void
    {
        config(['services.elastic_email.api_key' => null]);
        try {
            Mail::mailer('elastic_email')->raw('A test', fn ($message) => $message->to('staff@example.test')->subject('Test'));
            $this->fail('A missing key must prevent sending.');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('API key is not configured', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_api_errors_are_redacted_and_not_automatically_retried(): void
    {
        Http::fake(['api.elasticemail.com/*' => Http::response(['Error' => 'private diagnostic test-api-key'], 500)]);
        try {
            Mail::mailer('elastic_email')->raw('A test', fn ($message) => $message->to('staff@example.test')->subject('Test'));
            $this->fail('A rejected API request must fail.');
        } catch (TransportException $exception) {
            $this->assertStringContainsString('HTTP 500', $exception->getMessage());
            $this->assertStringNotContainsString('private diagnostic', $exception->getMessage());
            $this->assertStringNotContainsString('test-api-key', $exception->getMessage());
        }
        Http::assertSentCount(1);
    }
}
