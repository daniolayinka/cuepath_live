<?php

namespace Tests\Feature;

use App\EmailOperations;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ElasticEmailTest extends TestCase
{
    private User $customer;

    private string $token;

    private int $recipient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['services.elastic_email.webhook_secret' => str_repeat('s', 64), 'services.elastic_email.webhook_id' => 'test-webhook', 'inertia.ssr.enabled' => false]);
        $admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->customer = User::factory()->create(['marketing_opt_in' => true]);
        $this->token = Str::random(64);
        $campaign = DB::table('email_campaigns')->insertGetId(['name' => 'Elastic test', 'mode' => 'email_only', 'draft' => '{}', 'snapshot' => '{}', 'status' => 'completed', 'version' => 1, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->recipient = DB::table('campaign_recipients')->insertGetId(['campaign_id' => $campaign, 'user_id' => $this->customer->id, 'email' => strtolower($this->customer->email), 'status' => 'accepted', 'accepted_at' => now(),
            'token_hash' => hash('sha256', $this->token), 'token_ciphertext' => Crypt::encryptString($this->token), 'message_id' => 'smtp-rfc-id', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_signed_provider_postback_matches_smtp_messages_and_replays_are_idempotent(): void
    {
        $data = $this->data();
        $this->deliver($data)->assertOk();
        $this->deliver(array_reverse($data, true))->assertOk();
        $this->assertDatabaseHas('campaign_recipients', ['id' => $this->recipient, 'status' => 'delivered', 'message_id' => 'elastic-provider-id']);
        $this->assertDatabaseCount('campaign_events', 1);
    }

    public function test_tampering_expired_signatures_and_wrong_webhook_id_are_rejected(): void
    {
        $this->deliver($this->data(), 'wrong-secret')->assertUnauthorized();
        $this->deliver($this->data(), timestamp: now()->subMinutes(6)->timestamp)->assertUnauthorized();
        config(['services.elastic_email.webhook_id' => 'other-hook']);
        $this->deliver($this->data())->assertUnauthorized();
        $this->assertDatabaseCount('campaign_events', 0);
    }

    public function test_permanent_bounce_and_complaint_suppress_but_temporary_error_does_not(): void
    {
        $this->deliver($this->data(['status' => 'Error', 'category' => 'Timeout']))->assertOk();
        $this->assertDatabaseCount('email_suppressions', 0);
        $this->deliver($this->data(['status' => 'Error', 'category' => 'NoMailbox']))->assertOk();
        $this->assertDatabaseHas('email_suppressions', ['email' => strtolower($this->customer->email), 'reason' => 'hard_bounce']);
        $this->deliver($this->data(['status' => 'AbuseReport']))->assertOk();
        $this->deliver($this->data())->assertOk();
        $this->assertDatabaseHas('campaign_recipients', ['id' => $this->recipient, 'status' => 'complained']);
    }

    public function test_provider_unsubscribe_updates_consent_and_unmatched_or_mismatched_recipients_are_ignored(): void
    {
        $this->deliver($this->data(['to' => 'someone-else@example.test']))->assertOk();
        $this->assertDatabaseCount('campaign_events', 0);
        $this->deliver($this->data(['status' => 'Unsubscribed']))->assertOk();
        $this->assertFalse($this->customer->fresh()->marketing_opt_in);
        $this->assertNotNull(DB::table('campaign_recipients')->find($this->recipient)->unsubscribed_at);
    }

    public function test_own_open_and_click_tracking_is_not_double_counted_from_provider_notifications(): void
    {
        foreach (['Opened', 'Clicked', 'opened'] as $status) {
            $this->deliver($this->data(['status' => $status]))->assertOk();
        }
        $this->assertDatabaseCount('campaign_events', 0);
        $this->assertSame(0, (int) DB::table('campaign_recipients')->find($this->recipient)->open_count);
    }

    public function test_campaign_mailer_override_and_elastic_credentials_are_reported_without_exposing_secrets(): void
    {
        config(['mail.default' => 'log', 'campaigns.mailer' => 'elastic_email_smtp', 'mail.mailers.elastic_email_smtp.username' => 'sender', 'mail.mailers.elastic_email_smtp.password' => 'keep-private', 'mail.from.address' => 'hello@cuepathlive.com']);
        $status = app(EmailOperations::class)->status();
        $this->assertFalse($status['sandbox']);
        $this->assertSame('elastic_email_smtp', $status['mailer']);
        $this->assertTrue($status['elastic_events']);
        $this->assertStringNotContainsString('keep-private', json_encode($status));
    }

    public function test_provider_engagement_is_deduplicated_and_does_not_double_count_local_endpoints(): void
    {
        $recipient = DB::table('campaign_recipients')->find($this->recipient);
        DB::table('email_campaigns')->where('id', $recipient->campaign_id)->update(['snapshot' => json_encode(['tracking_source' => 'elastic_email'])]);
        $url = 'https://app.cuepathlive.com/billing';
        $link = DB::table('campaign_links')->insertGetId(['campaign_id' => $recipient->campaign_id, 'url' => $url, 'url_hash' => hash('sha256', $url)]);
        $this->deliver($this->data(['status' => 'Opened']))->assertOk();
        $this->deliver($this->data(['status' => 'Opened']))->assertOk();
        $this->deliver($this->data(['status' => 'Clicked', 'target' => $url]))->assertOk();
        $this->deliver($this->data(['status' => 'Clicked', 'target' => $url]))->assertOk();
        $this->get('/mail/open/'.$this->token)->assertOk();
        $this->get('/mail/click/'.$this->token.'/'.$link)->assertRedirect();
        $this->assertDatabaseHas('campaign_recipients', ['id' => $this->recipient, 'open_count' => 1, 'click_count' => 1]);
        $this->deliver($this->data(['status' => 'Clicked', 'target' => 'https://app.cuepathlive.com/email-preferences/test']))->assertOk();
        $this->assertDatabaseCount('campaign_events', 2);
        $this->assertDatabaseHas('campaign_events', ['event' => 'click', 'link_id' => $link]);
        $this->customer->forceFill(['marketing_opt_in' => false])->save();
        $this->deliver($this->data(['status' => 'Opened', 'date' => '2026-12-11 06:00:00']))->assertOk();
        $this->assertDatabaseCount('campaign_events', 2);
    }

    /** @param array<string, string> $overrides @return array<string, string> */
    private function data(array $overrides = []): array
    {
        return [...['status' => 'Sent', 'to' => strtolower($this->customer->email), 'postback' => $this->token, 'messageid' => 'elastic-provider-id', 'transaction' => 'provider-transaction', 'date' => '2026-12-11 05:00:00', 'category' => 'Unknown'], ...$overrides];
    }

    /** @param array<string, string> $data */
    private function deliver(array $data, ?string $secret = null, ?int $timestamp = null): TestResponse
    {
        $path = '/webhooks/elastic-email';
        $timestamp ??= now()->timestamp;
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp."\nPOST\n".$path."\n".$body, $secret ?? str_repeat('s', 64));

        return $this->call('POST', $path, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ELASTICEMAIL_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_ELASTICEMAIL_WEBHOOK_ID' => 'test-webhook', 'HTTP_X_ELASTICEMAIL_SIGNATURE' => 'v1='.str_repeat('0', 64).', v1='.$signature], content: $body);
    }
}
