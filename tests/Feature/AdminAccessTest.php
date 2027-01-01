<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
use App\Notifications\AdminVerificationCode;
use App\StaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }

    public function test_guests_and_customer_owners_cannot_open_admin_or_request_codes(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->getJson('/admin/accounts')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        foreach (['/admin', '/admin/accounts', '/admin/payments', '/admin/audit', '/admin/verify'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/admin/verify/send')->assertForbidden();
        $this->post('/admin/verify', ['code' => '123456'])->assertForbidden();
    }

    public function test_customer_access_denial_explains_the_current_account_and_allows_safe_account_switching(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/admin')->assertForbidden()->assertInertia(fn (Page $page) => $page
            ->component('AdminAccessDenied')->where('email', $customer->email)->where('urls.logout', url('/logout'))->where('urls.studio', url('/')));
        $this->getJson('/admin')->assertForbidden()->assertJsonPath('message', 'This account does not have staff access. Sign in with a staff account.');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($customer->fresh()->staff_role);
    }

    public function test_staff_require_a_separate_verified_session_and_private_headers(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->get('/admin')->assertRedirect('/admin/verify')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->getJson('/admin/accounts')->assertForbidden();
        $this->get('/admin/verify')->assertOk()->assertInertia(fn (Page $page) => $page->component('AdminVerification'));
        $this->verified($staff)->get('/admin')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('admin_audit_events', ['actor_id' => $staff->id, 'action' => 'admin.index']);
    }

    public function test_code_verification_is_session_bound_single_use_and_redacted_from_audit(): void
    {
        Notification::fake();
        $staff = $this->staff();
        $this->actingAs($staff)->post('/admin/verify/send')->assertRedirect('/admin/verify');
        $code = Notification::sent($staff, AdminVerificationCode::class)->first()->code;
        $this->post('/admin/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/admin/verify', ['code' => $code])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->post('/admin/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertStringNotContainsString($code, DB::table('admin_audit_events')->get()->toJson());
    }

    public function test_expired_codes_and_resend_replaced_codes_are_rejected(): void
    {
        Notification::fake();
        $staff = $this->staff();
        $this->actingAs($staff)->post('/admin/verify/send')->assertRedirect();
        $old = Notification::sent($staff, AdminVerificationCode::class)->last()->code;
        $this->travel(2)->minutes();
        $this->post('/admin/verify/send')->assertRedirect();
        $new = Notification::sent($staff, AdminVerificationCode::class)->last()->code;
        if ($old !== $new) {
            $this->post('/admin/verify', ['code' => $old])->assertSessionHasErrors('code');
        }
        $this->travel(11)->minutes();
        $this->post('/admin/verify', ['code' => $new])->assertSessionHasErrors('code');
    }

    public function test_code_send_and_guessing_are_rate_limited(): void
    {
        Notification::fake();
        $this->actingAs($this->staff())->post('/admin/verify/send')->assertRedirect();
        $this->freezeTime();
        $this->postJson('/admin/verify/send')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->post('/admin/verify/send')->assertRedirect('/admin/verify');
        $this->get('/admin/verify')->assertInertia(fn (Page $page) => $page->where('cooldowns.send', fn ($wait) => $wait >= 59 && $wait <= 60)->where('cooldowns.confirm', 0));
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/admin/verify', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->postJson('/admin/verify', ['code' => '000000'])->assertTooManyRequests()->assertHeader('Retry-After', '600');
        $this->post('/admin/verify', ['code' => '000000'])->assertRedirect('/admin/verify');
        $this->travel(61)->seconds();
        $this->get('/admin/verify')->assertInertia(fn (Page $page) => $page->where('cooldowns.send', 0)->where('cooldowns.confirm', 539));
        $this->travel(539)->seconds();
        $this->get('/admin/verify')->assertInertia(fn (Page $page) => $page->where('cooldowns.send', 0)->where('cooldowns.confirm', 0));
    }

    /** @return array<string, array{string}> */
    public static function staffRoles(): array
    {
        return [
            'administrator' => ['administrator'],
            'support' => ['support'],
            'editorial_executive' => ['editorial_executive'],
            'editorial_manager' => ['editorial_manager'],
        ];
    }

    #[DataProvider('staffRoles')]
    public function test_staff_verification_expires_after_eight_hours_and_cannot_transfer_between_users(string $role): void
    {
        $verifiedAt = $this->freezeTime();
        $staff = $this->staff($role);
        $this->verified($staff)->get('/admin')->assertOk();
        $this->travelTo($verifiedAt->copy()->addMinutes(31));
        $this->get('/admin')->assertOk();
        $this->travelTo($verifiedAt->copy()->addHours(8)->subSecond());
        $this->get('/admin')->assertOk();
        $this->travelTo($verifiedAt->copy()->addHours(8));
        $this->get('/admin')->assertRedirect('/admin/verify')->assertSessionMissing('admin_verification');
        $this->getJson('/admin')->assertForbidden();
        $this->verified($staff)->actingAs($this->staff())->get('/admin')->assertRedirect('/admin/verify');
    }

    public function test_role_change_or_revocation_invalidates_existing_admin_sessions(): void
    {
        $staff = $this->staff();
        $this->verified($staff);
        $this->artisan('admin:staff', ['email' => $staff->email, 'role' => 'support', '--reason' => 'Support access only'])->assertSuccessful();
        $this->actingAs($staff->fresh())->get('/admin')->assertRedirect('/admin/verify');
        $this->verified($staff->fresh());
        $this->artisan('admin:staff', ['email' => $staff->email, 'role' => 'revoke', '--reason' => 'Staff access ended'])->assertSuccessful();
        $this->actingAs($staff->fresh())->get('/admin')->assertForbidden();
    }

    public function test_inactive_and_unverified_staff_are_denied(): void
    {
        $staff = $this->staff();
        $staff->forceFill(['email_verified_at' => null])->save();
        $this->verified($staff)->get('/admin')->assertForbidden();
        $staff->forceFill(['email_verified_at' => now(), 'is_active' => false])->save();
        $this->verified($staff)->get('/admin')->assertForbidden();
    }

    /** @return array<string, array{string, string, int}> */
    public static function rolePermissions(): array
    {
        return [
            'support accounts' => ['support', 'accounts', 200],
            'support payments' => ['support', 'payments', 403],
            'support audit' => ['support', 'audit', 403],
            'editor accounts' => ['editorial_executive', 'accounts', 403],
            'editor payments' => ['editorial_executive', 'payments', 403],
            'editor audit' => ['editorial_executive', 'audit', 403],
            'publisher accounts' => ['editorial_manager', 'accounts', 403],
            'publisher payments' => ['editorial_manager', 'payments', 403],
            'publisher audit' => ['editorial_manager', 'audit', 403],
            'admin accounts' => ['administrator', 'accounts', 200],
            'admin payments' => ['administrator', 'payments', 200],
            'admin audit' => ['administrator', 'audit', 200],
        ];
    }

    #[DataProvider('rolePermissions')]
    public function test_permissions_are_enforced_on_direct_requests(string $role, string $section, int $status): void
    {
        $this->verified($this->staff($role))->get('/admin/'.$section)->assertStatus($status);
    }

    public function test_content_roles_do_not_receive_customer_or_billing_overview(): void
    {
        $this->verified($this->staff('editorial_executive'))->get('/admin')->assertInertia(fn (Page $page) => $page
            ->component('Admin')->where('overview', null)->has('navigation', 4));
    }

    public function test_migration_binds_only_the_existing_principal_and_preserves_workspace_membership(): void
    {
        if (DB::connection()->getDatabaseName() !== ':memory:') {
            $this->markTestSkipped('Migration replay requires an isolated in-memory database.');
        }
        $migration = require database_path('migrations/2027_01_01_153231_establish_staff_access_boundaries.php');
        $migration->down();
        $principal = User::factory()->create(['email' => 'teaminventivo22@gmail.com', 'staff_role' => 'administrator']);
        $member = User::factory()->create(['account_owner_id' => $principal->id, 'staff_role' => 'publisher']);
        $editor = User::factory()->create(['staff_role' => 'editor']);
        $migration->up();
        $this->assertTrue(StaffAccess::isSuper($principal));
        $this->assertSame('editorial_manager', $member->fresh()->staff_role);
        $this->assertSame($principal->id, $member->fresh()->account_owner_id);
        $this->assertSame('editorial_executive', $editor->fresh()->staff_role);
    }

    public function test_staff_cannot_be_granted_by_customer_signup_or_mass_assignment(): void
    {
        Notification::fake();
        $this->post('/register', [
            'name' => 'Customer', 'email' => 'customer@example.test', 'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!', 'staff_role' => 'administrator', 'staff_access_version' => 999,
        ])->assertRedirect();
        $this->assertNull(User::where('email', 'customer@example.test')->first()->staff_role);
        $this->assertFalse((new User)->isFillable('staff_role'));
        $this->assertFalse((new User)->isFillable('staff_access_version'));
    }

    public function test_staff_provisioning_requires_verified_existing_account_and_a_reason_and_is_audited(): void
    {
        $user = User::factory()->create();
        $this->artisan('admin:staff', ['email' => $user->email, 'role' => 'administrator'])->assertFailed();
        $this->artisan('admin:staff', ['email' => 'missing@example.test', 'role' => 'administrator', '--reason' => 'Initial provisioning'])->assertFailed();
        $this->artisan('admin:staff', ['email' => $user->email, 'role' => 'administrator', '--reason' => 'Initial provisioning'])->assertSuccessful();
        $this->assertSame('administrator', $user->fresh()->staff_role);
        $this->assertDatabaseHas('admin_audit_events', ['actor_id' => null, 'target_user_id' => $user->id, 'action' => 'admin.staff.changed']);
        $unverified = User::factory()->unverified()->create();
        $this->artisan('admin:staff', ['email' => $unverified->email, 'role' => 'administrator', '--reason' => 'Initial provisioning'])->assertFailed();
    }

    public function test_accounts_are_searchable_paginated_and_do_not_expose_private_media_or_tokens(): void
    {
        $staff = $this->staff();
        $owner = User::factory()->create(['name' => 'Find this workspace']);
        User::factory()->count(22)->create();
        MediaAsset::create(['group_id' => $this->mediaGroupId('image', $owner->id), 'user_id' => $owner->id, 'title' => 'Secret media title', 'kind' => 'image', 'source' => 'r2', 'status' => 'ready', 'size' => 1024, 'path' => 'private-secret-path']);
        $this->verified($staff)->get('/admin/accounts')->assertInertia(fn (Page $page) => $page->has('records.data', 20)->where('records.total', 24));
        $this->post('/admin/accounts/lookup', ['search' => $owner->email])->assertRedirect(route('admin.accounts.show', ['user' => $owner->id]));
        $this->get('/admin/accounts?search=Find%20this%20workspace')->assertInertia(fn (Page $page) => $page
            ->where('records.total', 1)->where('records.data.0.id', $owner->id)->where('records.data.0.storage_bytes', 1024)
            ->missing('records.data.0.password')->missing('records.data.0.remember_token'))
            ->assertDontSee('Secret media title')->assertDontSee('private-secret-path');
        $this->get('/admin/accounts?search='.str_repeat('x', 101))->assertSessionHasErrors('search');
    }

    public function test_overview_counts_only_recorded_live_paid_ngn_receipts_in_period_and_separates_pending(): void
    {
        $staff = $this->staff();
        $base = ['user_id' => $staff->id, 'interval' => 'monthly', 'amount' => 500000, 'currency' => 'NGN', 'email' => $staff->email,
            'environment' => 'live', 'status' => 'paid', 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        foreach ([$base, [...$base, 'status' => 'pending'], [...$base, 'status' => 'initiation_failed'], [...$base, 'environment' => 'sandbox'], [...$base, 'interval' => 'test'], [...$base, 'paid_at' => now()->subMonths(2)], [...$base, 'currency' => 'USD']] as $payment) {
            DB::table('billing_payments')->insert([...$payment, 'id' => Str::uuid()->toString(), 'reference' => Str::random(30), 'checkout_url' => 'https://secret-checkout.example.test']);
        }
        $this->verified($staff)->get('/admin')->assertInertia(fn (Page $page) => $page
            ->where('overview.live_receipts_kobo', 500000)->where('overview.pending_live_payments', 1)->where('overview.failed_live_checkouts', 1));
        $this->get('/admin/payments')->assertInertia(fn (Page $page) => $page->where('records.total', 7)->missing('records.data.0.checkout_url'))
            ->assertDontSee('secret-checkout');
        $this->verified($this->staff('support'))->get('/admin')->assertInertia(fn (Page $page) => $page->missing('overview.live_receipts_kobo'));
    }

    public function test_admin_stays_on_app_host_with_public_get_redirects_and_public_writes_denied(): void
    {
        config(['customer.separate_hosts' => true]);
        $this->get('https://cuepathlive.com/admin')->assertRedirect('https://app.cuepathlive.com/admin');
        $this->post('https://cuepathlive.com/admin/verify/send')->assertNotFound();
        $this->verified($this->staff())->get('https://app.cuepathlive.com/admin')->assertOk();
    }

    private function staff(string $role = 'administrator'): User
    {
        return User::factory()->create(['staff_role' => $role]);
    }

    private function verified(User $user): static
    {
        return $this->actingAs($user)->withSession(['admin_verification' => [
            'user_id' => $user->id, 'version' => $user->staff_access_version, 'verified_at' => now()->timestamp,
        ]]);
    }
}
