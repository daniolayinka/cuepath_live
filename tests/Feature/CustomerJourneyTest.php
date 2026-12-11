<?php

namespace Tests\Feature;

use App\CustomerJourney;
use App\Jobs\SendSubscriptionFollowup;
use App\Models\User;
use App\Notifications\SubscriptionFollowup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class CustomerJourneyTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($this->admin)->withSession(['admin_verification' => ['user_id' => $this->admin->id, 'version' => 0, 'verified_at' => now()->timestamp]]);
        Notification::fake();
        Queue::fake();
    }

    public function test_journey_segments_are_current_record_states_and_staff_are_excluded(): void
    {
        User::factory()->unverified()->create();
        User::factory()->create(['onboarding_required' => true]);
        $this->customer();
        $this->customer(['paid_until' => now()->addDay()]);
        $this->customer(['paid_until' => now()->subDay()]);
        $this->get('/admin/marketing')->assertOk()->assertInertia(fn (Page $page) => $page
            ->where('customers.total', 5)->where('stageCounts.unverified', 1)->where('stageCounts.onboarding', 1)->where('stageCounts.free_workspace', 1)
            ->where('stageCounts.active_access', 1)->where('stageCounts.expired', 1));
        $this->get('/admin/marketing?stage=expired')->assertInertia(fn (Page $page) => $page->where('customers.total', 1)->where('customers.data.0.stage', 'expired'));
    }

    public function test_followups_are_drafts_until_explicitly_queued_and_sending_is_idempotent(): void
    {
        $user = $this->customer();
        $id = $this->draft($user);
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
        $this->post('/admin/marketing/followups/'.$id, ['action' => 'queue'])->assertRedirect();
        Queue::assertPushed(SendSubscriptionFollowup::class, fn ($job): bool => $job->followupId === $id);
        $this->assertDatabaseHas('subscription_followups', ['id' => $id, 'status' => 'queued']);
        (new SendSubscriptionFollowup($id))->handle(app(CustomerJourney::class));
        (new SendSubscriptionFollowup($id))->handle(app(CustomerJourney::class));
        Notification::assertSentToTimes($user, SubscriptionFollowup::class, 1);
        $this->assertDatabaseHas('subscription_followups', ['id' => $id, 'status' => 'accepted']);
        Notification::assertSentTo($user, SubscriptionFollowup::class, fn (SubscriptionFollowup $notification): bool => str_contains($notification->body, $user->name) && str_contains($notification->preferencesUrl, '/email-preferences/'));
    }

    public function test_sending_rechecks_opt_in_and_active_access_after_queueing(): void
    {
        $user = $this->customer();
        $id = $this->draft($user);
        $this->post('/admin/marketing/followups/'.$id, ['action' => 'queue'])->assertRedirect();
        $user->marketing_opt_in = false;
        $user->save();
        (new SendSubscriptionFollowup($id))->handle(app(CustomerJourney::class));
        Notification::assertNothingSent();
        $this->assertDatabaseHas('subscription_followups', ['id' => $id, 'status' => 'cancelled']);
        $user->marketing_opt_in = true;
        $user->save();
        $next = $this->draft($user);
        $this->post('/admin/marketing/followups/'.$next, ['action' => 'queue'])->assertRedirect();
        $user->paid_until = now()->addMonth();
        $user->save();
        (new SendSubscriptionFollowup($next))->handle(app(CustomerJourney::class));
        $this->assertDatabaseHas('subscription_followups', ['id' => $next, 'status' => 'cancelled']);
    }

    public function test_consent_verified_email_age_and_cooldown_are_required(): void
    {
        foreach ([['marketing_opt_in' => false], ['email_verified_at' => null], ['created_at' => now()], ['paid_until' => now()->addDay()]] as $state) {
            $user = $this->customer($state);
            $id = $this->draft($user);
            $this->postJson('/admin/marketing/followups/'.$id, ['action' => 'queue'])->assertUnprocessable();
        }
        $user = $this->customer();
        $id = $this->draft($user);
        DB::table('subscription_followups')->where('id', $id)->update(['status' => 'accepted', 'accepted_at' => now()]);
        $next = $this->draft($user);
        $this->postJson('/admin/marketing/followups/'.$next, ['action' => 'queue'])->assertUnprocessable();
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    public function test_preferences_links_are_signed_and_opting_out_cancels_queued_messages(): void
    {
        $user = $this->customer();
        $id = $this->draft($user);
        $this->post('/admin/marketing/followups/'.$id, ['action' => 'queue'])->assertRedirect();
        $this->get('/email-preferences/'.$user->id)->assertForbidden();
        $url = URL::signedRoute('preferences.show', ['user' => $user->id], absolute: false);
        $this->post($url, ['marketing_opt_in' => false])->assertRedirect();
        $this->assertFalse($user->fresh()->marketing_opt_in);
        $this->assertDatabaseHas('subscription_followups', ['id' => $id, 'status' => 'cancelled']);
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn (Page $page) => $page->where('optedIn', false));
    }

    public function test_recorded_events_allow_only_defined_context_and_page_views_are_deduplicated(): void
    {
        $user = $this->customer();
        app(CustomerJourney::class)->record('checkout_started', $user, ['plan_slug' => 'paid', 'token' => 'private-output-token', 'email' => $user->email]);
        $event = DB::table('customer_journey_events')->first();
        $this->assertStringNotContainsString('private-output-token', $event->context);
        $this->assertStringNotContainsString($user->email, $event->context);
        $this->post('/logout');
        $this->get('https://cuepathlive.com/')->assertOk();
        $this->get('https://cuepathlive.com/')->assertOk();
        $this->assertSame(1, DB::table('customer_journey_events')->where('event', 'page_view')->count());
    }

    public function test_signup_consent_is_optional_and_staff_role_inputs_are_ignored(): void
    {
        $this->post('/logout');
        $this->post('/register', ['name' => 'New customer', 'email' => 'new-optin@example.test', 'password' => 'LongPassword123!', 'password_confirmation' => 'LongPassword123!',
            'marketing_opt_in' => true, 'staff_role' => 'administrator'])->assertRedirect();
        $user = User::where('email', 'new-optin@example.test')->firstOrFail();
        $this->assertTrue($user->marketing_opt_in);
        $this->assertNotNull($user->marketing_opt_in_at);
        $this->assertNull($user->staff_role);
        $this->assertDatabaseHas('customer_journey_events', ['user_id' => $user->id, 'event' => 'registered']);
    }

    /** @param array<string, mixed> $state */
    public function test_followup_stops_when_the_creator_loses_permission_or_customer_becomes_active_again(): void
    {
        $user = $this->customer();
        $id = $this->draft($user);
        $this->post('/admin/marketing/followups/'.$id, ['action' => 'queue'])->assertRedirect();
        $this->admin->forceFill(['staff_role' => 'support'])->save();
        (new SendSubscriptionFollowup($id))->handle(app(CustomerJourney::class));
        $this->assertDatabaseHas('subscription_followups', ['id' => $id, 'status' => 'cancelled']);
        Notification::assertNothingSent();
        $this->admin->forceFill(['staff_role' => 'administrator'])->save();
        $next = $this->draft($user);
        $this->post('/admin/marketing/followups/'.$next, ['action' => 'queue'])->assertRedirect();
        app(CustomerJourney::class)->record('studio_opened', $user);
        (new SendSubscriptionFollowup($next))->handle(app(CustomerJourney::class));
        $this->assertDatabaseHas('subscription_followups', ['id' => $next, 'status' => 'cancelled']);
        Notification::assertNothingSent();
    }

    private function customer(array $state = []): User
    {
        return User::factory()->create(['marketing_opt_in' => true, 'marketing_opt_in_at' => now()->subDays(3), 'created_at' => now()->subDays(2), ...$state]);
    }

    private function draft(User $user): int
    {
        $this->post('/admin/marketing/followups', ['user_id' => $user->id, 'subject' => 'Continue your subscription', 'body' => 'Hello {{name}}, you can continue at {{subscription_url}}.', 'reason' => 'Review an incomplete subscription'])->assertRedirect();

        return (int) DB::table('subscription_followups')->latest('id')->value('id');
    }
}
