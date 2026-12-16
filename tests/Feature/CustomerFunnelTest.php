<?php

namespace Tests\Feature;

use App\CustomerFunnel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class CustomerFunnelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->freezeTime();
        config(['inertia.ssr.enabled' => false]);
        Notification::fake();
    }

    public function test_funnel_tracks_one_ordered_signup_cohort_and_excludes_sandbox_payments_and_nonowners(): void
    {
        $unverified = User::factory()->unverified()->create();
        $this->event($unverified, 'registered', 10);
        foreach (['live', 'sandbox'] as $environment) {
            $user = User::factory()->create(['email_verified_at' => now()->subDays(9)]);
            $this->event($user, 'registered', 10);
            $this->event($user, 'email_verified', 9);
            $this->event($user, 'onboarding_completed', 8);
            $this->payment($user, $environment);
        }
        $staff = User::factory()->create(['staff_role' => 'administrator']);
        $this->event($staff, 'registered', 10);
        $member = User::factory()->create(['account_owner_id' => $unverified->id]);
        $this->event($member, 'registered', 10);
        $old = User::factory()->create();
        $this->event($old, 'registered', 40);
        $report = app(CustomerFunnel::class)->report();
        $this->assertSame([3, 2, 2, 1, 1], array_column($report['steps'], 'count'));
        $this->assertSame([null, 1, 0, 1, 0], array_column($report['steps'], 'dropoff'));
        $this->assertSame(66.7, $report['steps'][1]['conversion_rate']);
    }

    public function test_out_of_order_events_do_not_inflate_conversions_and_empty_denominators_stay_null(): void
    {
        $empty = app(CustomerFunnel::class)->report();
        $this->assertNull($empty['visit_to_signup_rate']);
        $this->assertNull($empty['steps'][1]['conversion_rate']);
        $user = User::factory()->create(['email_verified_at' => now()->subDays(9)]);
        $this->event($user, 'registered', 10);
        $this->event($user, 'onboarding_completed', 2);
        $this->payment($user, 'live');
        $this->assertSame([1, 1, 1, 0, 0], array_column(app(CustomerFunnel::class)->report()['steps'], 'count'));
    }

    public function test_browser_visitor_conversion_is_distinct_and_separate_from_signup_counts(): void
    {
        $visitor = (string) Str::uuid();
        $other = (string) Str::uuid();
        $this->landing($visitor, 15, ['page' => 'public.home', 'source' => 'newsletter']);
        $this->landing($visitor, 12, ['page' => 'public.features']);
        $this->landing($other, 14, ['page' => 'pricing']);
        foreach ([1, 2] as $index) {
            $user = User::factory()->create();
            DB::table('customer_journey_events')->insert(['user_id' => $user->id, 'visitor_id' => $visitor, 'event' => 'registered', 'context' => '{}', 'occurred_at' => now()->subDays(10)]);
        }
        $report = app(CustomerFunnel::class)->report();
        $this->assertSame(2, $report['visitors']);
        $this->assertSame(1, $report['registered_visitors']);
        $this->assertSame(50.0, $report['visit_to_signup_rate']);
        $this->assertSame(2, $report['steps'][0]['count']);
        $this->assertSame(1, (int) collect($report['sources'])->firstWhere('source', 'newsletter')->visitors);
    }

    public function test_sources_group_first_visits_as_unquoted_strings_and_count_distinct_visitors(): void
    {
        $visitor = (string) Str::uuid();
        $this->landing($visitor, 15, ['page' => 'public.home', 'source' => 'newsletter']);
        $this->landing($visitor, 15, ['page' => 'public.home', 'source' => 'newsletter']);
        $this->landing($visitor, 12, ['page' => 'public.features', 'source' => 'later-source']);
        $this->landing((string) Str::uuid(), 16, ['page' => 'public.home', 'source' => 'newsletter']);
        $this->landing((string) Str::uuid(), 14, ['page' => 'pricing']);
        $this->landing((string) Str::uuid(), 13, ['page' => 'public.blog', 'source' => 'partner "launch"']);

        $report = app(CustomerFunnel::class)->report();
        $sources = collect($report['sources'])->mapWithKeys(fn ($source): array => [$source->source => (int) $source->visitors])->all();
        ksort($sources);

        $this->assertSame(4, $report['visitors']);
        $this->assertSame(['direct / unknown' => 1, 'newsletter' => 2, 'partner "launch"' => 1], $sources);
    }

    public function test_cross_host_handoff_is_short_lived_signed_and_preserves_only_allowed_acquisition_tags(): void
    {
        config(['customer.separate_hosts' => true]);
        $this->get('https://cuepathlive.com/?utm_source=newsletter&utm_campaign=launch&password=private&utm_medium=email%40example.com')->assertOk();
        $publicVisitor = session('journey_visitor_id');
        $response = $this->get('https://cuepathlive.com/start/register')->assertRedirect();
        $target = $response->headers->get('Location');
        $this->assertStringStartsWith('https://app.cuepathlive.com/journey/accept/register?', $target);
        $this->assertStringNotContainsString('private', $target);
        $this->assertStringNotContainsString('example.com', $target);
        $this->withSession(['journey_visitor_id' => (string) Str::uuid()])->get($target)->assertRedirect('/register');
        $this->assertSame($publicVisitor, session('journey_visitor_id'));
        $this->assertSame(['source' => 'newsletter', 'campaign' => 'launch'], session('journey_acquisition'));
        $this->get($target.'&source=tampered')->assertForbidden();
        $this->travel(16)->minutes();
        $this->get($target)->assertForbidden();
        $this->get('https://cuepathlive.com/start/https://untrusted.test')->assertNotFound();
    }

    public function test_reporting_period_is_validated_and_admin_can_open_the_funnel(): void
    {
        $admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($admin)->withSession(['admin_verification' => ['user_id' => $admin->id, 'version' => 0, 'verified_at' => now()->timestamp]])
            ->get('/admin/marketing?days=7')->assertInertia(fn (Page $page) => $page->where('funnel.days', 7)->has('funnel.steps', 5));
        $this->getJson('/admin/marketing?days=999')->assertUnprocessable();
    }

    private function event(User $user, string $event, int $days): void
    {
        DB::table('customer_journey_events')->insert(['user_id' => $user->id, 'event' => $event, 'context' => '{}', 'occurred_at' => now()->subDays($days)]);
    }

    /** @param array<string, string> $context */
    private function landing(string $visitor, int $days, array $context): void
    {
        DB::table('customer_journey_events')->insert(['visitor_id' => $visitor, 'event' => 'page_view', 'context' => json_encode($context, JSON_THROW_ON_ERROR), 'occurred_at' => now()->subDays($days)]);
    }

    private function payment(User $user, string $environment): void
    {
        DB::table('billing_payments')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'email' => $user->email, 'reference' => 'CuePath'.Str::random(30), 'environment' => $environment, 'interval' => 'monthly', 'amount' => 500000, 'currency' => 'NGN', 'status' => 'paid', 'created_at' => now()->subDays(7), 'updated_at' => now(), 'paid_at' => now()->subDays(6)]);
    }
}
