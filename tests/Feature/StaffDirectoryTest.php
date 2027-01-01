<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\StaffInvitation;
use App\StaffAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class StaffDirectoryTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        Notification::fake();
        $this->admin = User::factory()->create(['staff_role' => 'administrator']);
        $this->staff($this->admin);
    }

    private function staff(User $actor): void
    {
        $this->actingAs($actor)->withSession(['auth_version' => $actor->session_version, 'admin_verification' => ['user_id' => $actor->id, 'version' => $actor->staff_access_version, 'verified_at' => now()->timestamp]]);
    }

    private function invite(string $email): string
    {
        $this->post('/admin/staff', ['mode' => 'invite', 'email' => $email, 'role' => 'administrator', 'reason' => 'Staff onboarding'])->assertRedirect(route('admin.staff'));
        $url = '';
        Notification::assertSentOnDemand(StaffInvitation::class, function (StaffInvitation $invite, array $channels, object $recipient) use ($email, &$url): bool {
            if ($recipient->routes['mail'] !== $email) {
                return false;
            }
            $url = $invite->url;

            return true;
        });

        return $url;
    }

    public function test_ordinary_admin_appoints_an_admin_and_directory_hides_customer_addresses(): void
    {
        $member = User::factory()->create(['account_owner_id' => $this->admin->id]);
        $this->post('/admin/staff', ['mode' => 'assign', 'email' => $member->email, 'role' => 'administrator', 'reason' => 'Operations lead'])->assertRedirect(route('admin.staff'));
        $this->assertSame('administrator', $member->fresh()->staff_role);
        $this->assertSame($this->admin->id, $member->fresh()->account_owner_id);
        $this->assertFalse(StaffAccess::isSuper($member->fresh()));
        $this->get('/admin/staff')->assertOk()->assertInertia(fn (Page $page) => $page->component('AdminStaff')->has('records.data', 2))->assertDontSee($member->email);
        $this->staff(User::factory()->create(['staff_role' => 'support']));
        $this->get('/admin/staff')->assertForbidden();
        $this->postJson('/admin/staff', [])->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_invitation_requires_the_verified_recipient_and_one_explicit_acceptance(): void
    {
        $email = 'new-staff@example.test';
        $url = $this->invite($email);
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $user = User::factory()->unverified()->create(['email' => $email]);
        $this->actingAs($user)->postJson($url)->assertForbidden();
        $user->markEmailAsVerified();
        $this->actingAs($user)->get($url)->assertOk()->assertInertia(fn (Page $p) => $p->where('canAccept', true));
        $this->assertNull($user->fresh()->staff_role);
        $this->post($url.'&role=marketing_manager')->assertForbidden();
        $this->post($url)->assertRedirect(route('admin.verify'));
        $this->post($url)->assertGone();
        $this->assertSame('administrator', $user->fresh()->staff_role);
        $this->assertFalse(StaffAccess::isSuper($user->fresh()));
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'staff.invitation.accepted', 'target_user_id' => $user->id]);
    }

    public function test_expiry_and_issuer_role_transition_invalidate_outstanding_invites(): void
    {
        $url = $this->invite('pending@example.test');
        $recipient = User::factory()->create(['email' => 'pending@example.test']);
        $this->admin->forceFill(['staff_access_version' => $this->admin->staff_access_version + 1])->save();
        $this->actingAs($recipient)->post($url)->assertForbidden();
        $this->travel(49)->hours();
        $this->get($url)->assertForbidden();
        $this->assertNull($recipient->fresh()->staff_role);
    }

    public function test_protected_principal_cannot_be_reassigned_through_the_directory(): void
    {
        $principal = User::factory()->create(['email' => 'teaminventivo22@gmail.com', 'staff_role' => 'administrator']);
        DB::table('super_admin_principal')->insert(['id' => 1, 'user_id' => $principal->id]);
        $this->postJson('/admin/staff', ['mode' => 'assign', 'email' => $principal->email, 'role' => 'support', 'reason' => 'Role change'])->assertForbidden();
        $this->assertTrue(StaffAccess::isSuper($principal->fresh()));
        $this->postJson('/admin/staff', ['mode' => 'assign', 'email' => $this->admin->email, 'role' => 'super_admin', 'reason' => 'Role change'])->assertJsonValidationErrors('role');
    }
}
