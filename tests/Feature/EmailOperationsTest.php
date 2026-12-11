<?php

namespace Tests\Feature;

use App\EmailOperations;
use App\Jobs\SendSubscriptionFollowup;
use App\Models\User;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class EmailOperationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['inertia.ssr.enabled' => false]);
    }

    public function test_sandbox_and_missing_workers_are_reported_without_exposing_credentials(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'sandbox.smtp.mailtrap.io', 'mail.mailers.smtp.password' => 'never-expose-this', 'campaigns.webhook_secret' => null]);
        $status = app(EmailOperations::class)->status();
        $this->assertTrue($status['sandbox']);
        $this->assertSame('attention', collect($status['checks'])->keyBy('key')['worker']['state']);
        $this->assertStringNotContainsString('never-expose-this', json_encode($status));
        $this->artisan('email:status', ['--json' => true])->expectsOutputToContain('sandbox')->assertSuccessful();
    }

    public function test_only_a_matching_worker_marks_the_campaign_queue_observed_and_heartbeats_expire(): void
    {
        $this->freezeTime();
        $operations = app(EmailOperations::class);
        $operations->workerHeartbeat(new Looping('database', 'default'));
        $this->assertNull(Cache::get('email-operations:worker'));
        $operations->workerHeartbeat(new Looping('database', 'campaigns,default'));
        $operations->schedulerHeartbeat();
        $states = collect($operations->status()['checks'])->keyBy('key');
        $this->assertSame('observed', $states['worker']['state']);
        $this->assertSame('observed', $states['scheduler']['state']);
        $this->travel(4)->minutes();
        $this->assertSame('attention', collect($operations->status()['checks'])->keyBy('key')['worker']['state']);
    }

    public function test_followups_use_the_async_campaign_queue_even_when_default_queue_is_sync(): void
    {
        config(['queue.default' => 'sync']);
        $job = new SendSubscriptionFollowup(42);
        $this->assertSame('database', $job->connection);
        $this->assertSame('campaigns', $job->queue);
    }

    public function test_operations_exposes_redacted_readiness_to_authorised_staff_only(): void
    {
        $user = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($user)->withSession(['admin_verification' => ['user_id' => $user->id, 'version' => 0, 'verified_at' => now()->timestamp]])
            ->get('/admin/operations')->assertInertia(fn (Page $page) => $page->has('emailReadiness.checks', 6)->where('emailReadiness.queue', 'campaigns'));
        $this->actingAs(User::factory()->create())->get('/admin/operations')->assertForbidden();
    }
}
