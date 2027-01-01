<?php

namespace Tests\Feature;

use App\CampaignAudience;
use App\CampaignService;
use App\Jobs\SendCampaignRecipient;
use App\Mail\CampaignMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class CampaignWorkflowTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['inertia.ssr.enabled' => false]);
        $this->admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->staff($this->admin);
        Queue::fake();
        Mail::fake();
    }

    public function test_email_only_campaign_never_creates_a_blog_and_requires_recipient_review(): void
    {
        $customer = User::factory()->create(['marketing_opt_in' => true]);
        $initialContentCount = DB::table('content_entries')->count();
        $id = $this->create();
        $this->assertDatabaseCount('content_entries', $initialContentCount);
        $this->postJson('/admin/campaigns/'.$id.'/action', ['version' => 1, 'action' => 'send'])->assertUnprocessable()->assertJsonValidationErrors('action');
        Queue::assertNothingPushed();
        Mail::assertNothingSent();
        $this->review($id);
        $this->assertDatabaseHas('campaign_recipients', ['campaign_id' => $id, 'user_id' => $customer->id, 'status' => 'reviewed']);
        $this->post('/admin/campaigns/'.$id.'/action', ['version' => 2, 'action' => 'send'])->assertRedirect();
        Queue::assertPushed(SendCampaignRecipient::class, 1);
        $recipient = DB::table('campaign_recipients')->first();
        $job = new SendCampaignRecipient($recipient->id);
        $job->handle(app(CampaignService::class), app(CampaignAudience::class));
        $job->handle(app(CampaignService::class), app(CampaignAudience::class));
        Mail::assertSent(CampaignMessage::class, 1);
        $this->assertDatabaseHas('campaign_recipients', ['id' => $recipient->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('email_campaigns', ['id' => $id, 'status' => 'completed']);
        $this->assertDatabaseCount('content_entries', $initialContentCount);
        $this->get('https://cuepathlive.com/blog')->assertDontSee('Email-only campaign');
    }

    public function test_full_list_review_separates_the_creator_and_last_editor_from_the_reviewer(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $id = $this->create();
        $url = '/admin/campaigns/'.$id;
        $this->postJson($url.'/action', ['version' => 1, 'action' => 'review'])->assertForbidden();
        $this->staff(User::factory()->create(['staff_role' => 'marketing_manager']));
        $this->put($url, [...$this->data(), 'version' => 1])->assertRedirect();
        $this->postJson($url.'/action', ['version' => 2, 'action' => 'review'])->assertForbidden();
        $this->staff(User::factory()->create(['staff_role' => 'marketing_executive']));
        $this->postJson($url.'/action', ['version' => 2, 'action' => 'review'])->assertForbidden();
        $this->post($url.'/test')->assertRedirect();
        $this->assertDatabaseCount('campaign_recipients', 0);
        Queue::assertNothingPushed();
    }

    public function test_blog_and_email_are_created_together_but_publication_and_send_are_separate(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $id = $this->create(['mode' => 'blog_and_email', 'blog_title' => 'A shared guide', 'blog_slug' => 'shared-guide', 'blog_excerpt' => 'A useful introduction.', 'blog_author' => 'CuePath Team']);
        $campaign = DB::table('email_campaigns')->find($id);
        $this->assertNotNull($campaign->source_entry_id);
        $this->get('https://cuepathlive.com/blog/shared-guide')->assertNotFound();
        $this->postJson('/admin/campaigns/'.$id.'/action', ['version' => 1, 'action' => 'review'])->assertUnprocessable()->assertJsonValidationErrors('source_entry_id');
        $this->post('/admin/content/'.$campaign->source_entry_id.'/publication', ['action' => 'publish', 'version' => 1])->assertRedirect();
        $this->get('https://cuepathlive.com/blog/shared-guide')->assertOk();
        $this->review($id);
        $snapshot = json_decode(DB::table('email_campaigns')->find($id)->snapshot, true);
        $this->assertSame('https://cuepathlive.com/blog/shared-guide', $snapshot['blog_url']);
        Mail::assertNothingSent();
    }

    public function test_editing_after_review_invalidates_the_snapshot_and_stale_versions_are_rejected(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $id = $this->create();
        $this->review($id);
        $this->put('/admin/campaigns/'.$id, [...$this->data(), 'version' => 2, 'subject' => 'A revised subject'])->assertRedirect();
        $this->assertDatabaseHas('email_campaigns', ['id' => $id, 'status' => 'draft', 'snapshot' => null]);
        $this->assertDatabaseCount('campaign_recipients', 0);
        $this->postJson('/admin/campaigns/'.$id.'/action', ['version' => 2, 'action' => 'send'])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->postJson('/admin/campaigns/'.$id.'/action', ['version' => 3, 'action' => 'send'])->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_approved_content_and_recipient_set_stay_frozen_and_current_eligibility_is_rechecked(): void
    {
        $first = User::factory()->create(['marketing_opt_in' => true]);
        $id = $this->create();
        $this->review($id);
        User::factory()->create(['marketing_opt_in' => true]);
        $first->marketing_opt_in = false;
        $first->save();
        $this->post('/admin/campaigns/'.$id.'/action', ['version' => 2, 'action' => 'send'])->assertRedirect();
        $recipient = DB::table('campaign_recipients')->first();
        (new SendCampaignRecipient($recipient->id))->handle(app(CampaignService::class), app(CampaignAudience::class));
        $this->assertDatabaseCount('campaign_recipients', 1);
        $this->assertDatabaseHas('campaign_recipients', ['id' => $recipient->id, 'status' => 'skipped']);
        Mail::assertNothingSent();
        $this->putJson('/admin/campaigns/'.$id, [...$this->data(), 'version' => 4])->assertUnprocessable()->assertJsonValidationErrors('campaign');
    }

    public function test_scheduling_obeys_lagos_time_cancellation_and_sending_permission(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-03 07:00:00', 'UTC'));
        $this->staff($this->admin);
        User::factory()->create(['marketing_opt_in' => true]);
        $id = $this->create();
        $this->review($id);
        $this->post('/admin/campaigns/'.$id.'/action', ['version' => 2, 'action' => 'schedule', 'scheduled_at' => '2027-01-03T09:00'])->assertRedirect();
        $this->assertDatabaseHas('email_campaigns', ['id' => $id, 'scheduled_at' => '2027-01-03 08:00:00']);
        $this->artisan('campaigns:dispatch-due')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->travelTo(CarbonImmutable::parse('2027-01-03 08:01:00', 'UTC'));
        $this->artisan('campaigns:dispatch-due')->assertSuccessful();
        Queue::assertPushed(SendCampaignRecipient::class, 1);
        $this->staff($this->admin);
        $this->post('/admin/campaigns/'.$id.'/action', ['version' => 4, 'action' => 'cancel'])->assertRedirect();
        $recipient = DB::table('campaign_recipients')->first();
        (new SendCampaignRecipient($recipient->id))->handle(app(CampaignService::class), app(CampaignAudience::class));
        Mail::assertNothingSent();
    }

    public function test_editor_can_draft_but_test_but_cannot_see_recipient_records_or_send(): void
    {
        User::factory()->create(['marketing_opt_in' => true]);
        $id = $this->create();
        $this->review($id);
        $editor = User::factory()->create(['staff_role' => 'marketing_executive']);
        $this->staff($editor)->get('/admin/campaigns/'.$id)->assertOk()->assertInertia(fn (Page $page) => $page->where('canSend', false)->where('recipients', null));
        $this->post('/admin/campaigns/'.$id.'/action', ['version' => 2, 'action' => 'send'])->assertForbidden();
        $this->post('/admin/campaigns/'.$id.'/test')->assertRedirect();
        Mail::assertSent(CampaignMessage::class, fn ($mail) => $mail->hasTo($editor->email));
        $this->get('/admin/campaigns/segments')->assertForbidden();
        $this->staff(User::factory()->create(['staff_role' => 'support']))->get('/admin/campaigns')->assertForbidden();
    }

    public function test_preview_and_test_emails_do_not_generate_tracking_or_customer_sends(): void
    {
        $id = $this->create(['body_blocks' => [
            ['id' => Str::uuid()->toString(), 'type' => 'embed', 'embed_code' => '<iframe src="https://player.vimeo.com/video/123"></iframe>', 'title' => 'Event video', 'height' => 450],
        ]]);
        $this->get('/admin/campaigns/'.$id.'/preview')->assertOk()->assertDontSee('<iframe', false)->assertSee('View Event video')->assertDontSee('/mail/open/');
        $this->post('/admin/campaigns/'.$id.'/test')->assertRedirect();
        Mail::assertSent(CampaignMessage::class, fn (CampaignMessage $mail): bool => $mail->hasTo($this->admin->email) && $mail->messageData['openUrl'] === null && $mail->messageData['testMessage']);
        $this->assertDatabaseCount('campaign_recipients', 0);
    }

    public function test_audience_review_rejects_empty_audiences_and_does_not_bypass_suppressions(): void
    {
        $id = $this->create();
        $this->postJson('/admin/campaigns/'.$id.'/action', ['version' => 1, 'action' => 'review'])->assertUnprocessable()->assertJsonValidationErrors('audience_rules');
        $user = User::factory()->create(['marketing_opt_in' => true]);
        DB::table('email_suppressions')->insert(['email' => $user->email, 'reason' => 'hard_bounce', 'created_at' => now()]);
        $this->postJson('/admin/campaigns/'.$id.'/action', ['version' => 1, 'action' => 'review'])->assertUnprocessable();
        $this->assertDatabaseCount('campaign_recipients', 0);
    }

    /** @param array<string, mixed> $extra @return array<string, mixed> */
    private function data(array $extra = []): array
    {
        return ['name' => 'Email-only campaign', 'subject' => 'Our latest update', 'preheader' => 'A short preview.', 'mode' => 'email_only',
            'body_format' => 'blocks', 'body_blocks' => [['id' => Str::uuid()->toString(), 'type' => 'paragraph', 'html' => '<strong>Hello</strong>. <a href="https://cuepathlive.com/features">Explore features</a>']],
            'audience_rules' => app(CampaignAudience::class)->defaults(), ...$extra];
    }

    /** @param array<string, mixed> $extra */
    private function create(array $extra = []): int
    {
        $this->post('/admin/campaigns', $this->data($extra))->assertRedirect();

        return (int) DB::table('email_campaigns')->latest('id')->value('id');
    }

    private function review(int $id): void
    {
        $this->staff(User::factory()->create(['staff_role' => 'marketing_manager']));
        $this->post('/admin/campaigns/'.$id.'/action', ['version' => 1, 'action' => 'review'])->assertRedirect();
    }

    private function staff(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version' => (int) $user->session_version, 'admin_verification' => ['user_id' => $user->id, 'version' => $user->staff_access_version, 'verified_at' => now()->timestamp]]);
    }
}
