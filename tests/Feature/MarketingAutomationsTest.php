<?php

namespace Tests\Feature;

use App\CampaignAudience;
use App\CampaignService;
use App\Jobs\SendCampaignRecipient;
use App\Mail\CampaignMessage;
use App\MarketingAutomations;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MarketingAutomationsTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['inertia.ssr.enabled' => false]);
        $this->admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($this->admin)->withSession(['admin_verification' => ['user_id' => $this->admin->id, 'version' => 0, 'verified_at' => now()->timestamp]]);
        Mail::fake();
        Queue::fake();
    }

    public function test_rules_start_paused_and_only_administrators_can_enable_automatic_sending(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $this->post('/admin/automations', $this->data())->assertRedirect();
        $this->assertSame(0, app(MarketingAutomations::class)->dispatchDue());
        Queue::assertNothingPushed();
        $this->post('/admin/automations/1/action', ['action' => 'enable', 'version' => 1, 'reason' => 'Approve welcome reminder'])->assertRedirect();
        $this->assertSame(1, app(MarketingAutomations::class)->dispatchDue());
        $this->post('/admin/automations/1/action', ['action' => 'enable', 'version' => 2, 'reason' => 'Repeat approval safely'])->assertRedirect();
        $this->assertDatabaseHas('campaign_recipients', ['status' => 'queued']);
        $this->assertDatabaseHas('marketing_automation_rules', ['id' => 1, 'version' => 2]);
        $editor = User::factory()->create(['staff_role' => 'marketing_executive']);
        $this->actingAs($editor)->withSession(['admin_verification' => ['user_id' => $editor->id, 'version' => 0, 'verified_at' => now()->timestamp]])
            ->post('/admin/automations/1/action', ['action' => 'pause', 'version' => 2, 'reason' => 'Not permitted'])->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function triggers(): array
    {
        return array_map(fn (string $type): array => [$type], array_combine(array_keys(MarketingAutomations::TYPES), array_keys(MarketingAutomations::TYPES)));
    }

    #[DataProvider('triggers')]
    public function test_each_trigger_queues_once_and_uses_the_existing_campaign_pipeline(string $trigger): void
    {
        $user = User::factory()->create(['marketing_opt_in' => true, 'created_at' => now()->subDays($trigger === 'welcome' ? 2 : 60),
            'onboarding_required' => $trigger === 'onboarding', 'paid_until' => match ($trigger) {
                'renewal_due' => now()->addDays(5), 'expired' => now()->subDays(4), default => null
            }]);
        if ($trigger === 'onboarding') {
            $user->forceFill(['created_at' => now()->subDays(5)])->save();
        }
        if ($trigger === 'abandoned_checkout') {
            $this->payment($user);
        }
        if ($trigger === 'inactive') {
            DB::table('customer_journey_events')->insert(['user_id' => $user->id, 'event' => 'studio_opened', 'context' => '{}', 'occurred_at' => now()->subDays(35)]);
        }
        $this->enabledRule($trigger);
        $automations = app(MarketingAutomations::class);
        $this->assertSame(1, $automations->dispatchDue());
        $this->assertSame(0, $automations->dispatchDue());
        $this->assertDatabaseCount('marketing_automation_deliveries', 1);
        Queue::assertPushed(SendCampaignRecipient::class, 1);
        $recipient = DB::table('campaign_recipients')->first();
        (new SendCampaignRecipient($recipient->id))->handle(app(CampaignService::class), app(CampaignAudience::class));
        Mail::assertSent(CampaignMessage::class, 1);
        $this->assertDatabaseHas('email_campaigns', ['automation_rule_id' => 1, 'status' => 'completed']);
    }

    public function test_pause_or_template_edit_cancels_pending_messages_and_stale_versions_are_rejected(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $this->enabledRule('welcome');
        app(MarketingAutomations::class)->dispatchDue();
        $this->put('/admin/automations/1', [...$this->data(), 'version' => 2, 'subject' => 'Updated welcome'])->assertRedirect();
        $this->assertDatabaseHas('marketing_automation_rules', ['id' => 1, 'enabled' => false, 'version' => 3]);
        $this->assertDatabaseHas('campaign_recipients', ['status' => 'cancelled']);
        $this->postJson('/admin/automations/1/action', ['action' => 'enable', 'version' => 2, 'reason' => 'Stale approval'])->assertUnprocessable();
        $recipient = DB::table('campaign_recipients')->first();
        (new SendCampaignRecipient($recipient->id))->handle(app(CampaignService::class), app(CampaignAudience::class));
        Mail::assertNothingSent();
    }

    public function test_renewal_and_consent_are_rechecked_at_send_time(): void
    {
        $user = User::factory()->create(['marketing_opt_in' => true, 'paid_until' => now()->addDays(2)]);
        $this->enabledRule('renewal_due');
        app(MarketingAutomations::class)->dispatchDue();
        $user->forceFill(['paid_until' => now()->addMonth()])->save();
        $recipient = DB::table('campaign_recipients')->first();
        (new SendCampaignRecipient($recipient->id))->handle(app(CampaignService::class), app(CampaignAudience::class));
        Mail::assertNothingSent();
        $this->assertDatabaseHas('campaign_recipients', ['id' => $recipient->id, 'status' => 'skipped']);
    }

    public function test_unsubscribed_customers_and_staff_are_never_selected_and_pending_contact_prevents_overlapping_rules(): void
    {
        User::factory()->create(['marketing_opt_in' => false]);
        User::factory()->create(['marketing_opt_in' => true, 'staff_role' => 'marketing_executive']);
        User::factory()->create(['marketing_opt_in' => true, 'onboarding_required' => true, 'created_at' => now()->subDays(2)]);
        $this->enabledRule('welcome');
        $this->enabledRule('onboarding');
        $this->assertSame(1, app(MarketingAutomations::class)->dispatchDue());
        $this->assertDatabaseCount('email_campaigns', 1);
    }

    public function test_preview_is_escaped_and_does_not_send_or_create_recipients(): void
    {
        $this->post('/admin/automations', $this->data(['body' => '<script>alert(1)</script> Hello {{name}}']))->assertRedirect();
        $this->get('/admin/automations/1/preview')->assertOk()->assertDontSee('<script>', false)->assertSee('Open your workspace');
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('campaign_recipients', 0);
    }

    private function enabledRule(string $trigger): void
    {
        $this->post('/admin/automations', $this->data(['trigger' => $trigger, 'name' => $trigger]))->assertRedirect();
        $id = DB::table('marketing_automation_rules')->where('trigger', $trigger)->value('id');
        $this->post('/admin/automations/'.$id.'/action', ['action' => 'enable', 'version' => 1, 'reason' => 'Approve isolated test reminder'])->assertRedirect();
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function data(array $overrides = []): array
    {
        return [...['name' => 'Welcome reminder', 'trigger' => 'welcome', 'subject' => 'Welcome to CuePath', 'preheader' => '', 'body' => 'Hello {{name}}, prepare your next event in your workspace.', 'version' => 0, 'reason' => 'Prepare a customer reminder'], ...$overrides];
    }

    private function payment(User $user): void
    {
        DB::table('billing_payments')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'email' => $user->email, 'reference' => 'CuePath'.Str::random(30), 'environment' => 'live', 'interval' => 'monthly', 'amount' => 500000, 'currency' => 'NGN', 'status' => 'pending', 'created_at' => now()->subDays(2), 'updated_at' => now()]);
    }
}
