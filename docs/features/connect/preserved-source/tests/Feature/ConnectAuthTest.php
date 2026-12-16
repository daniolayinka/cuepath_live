<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConnectVerification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ConnectAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
    }

    public function test_member_registration_verifies_email_without_creating_a_studio_workspace(): void
    {
        Notification::fake();
        $this->get('/connect/login?next=/connect/communities/global-community')->assertOk();
        $this->post('/connect/register', ['name' => 'Community member', 'email' => ' MEMBER@example.test ', 'password' => 'secure-password-123', 'password_confirmation' => 'secure-password-123'])->assertRedirect('/connect/verify-email');
        $user = User::where('email', 'member@example.test')->firstOrFail();
        $this->assertNull($user->account_owner_id);
        $this->assertTrue($user->onboarding_required);
        $this->assertDatabaseCount('studio_states', 0);
        Notification::assertSentTo($user, ConnectVerification::class);
        $this->get('/connect')->assertRedirect('/connect/verify-email');
        $url = URL::temporarySignedRoute('connect.verification.verify', now()->addMinutes(10), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);
        $this->get($url)->assertRedirect('/connect/communities/global-community');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('studio_states', 0);
        $this->get('/')->assertRedirect('/onboarding');
    }

    public function test_existing_studio_identity_can_use_connect_without_changing_workspace_membership(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create(['account_owner_id' => $owner->id, 'password' => 'shared-password-123']);
        $this->post('/connect/login', ['email' => $member->email, 'password' => 'shared-password-123'])->assertRedirect('/connect');
        $this->get('/connect')->assertOk();
        $this->assertSame($owner->id, $member->fresh()->account_owner_id);
        $this->assertDatabaseCount('studio_states', 0);
    }

    public function test_member_login_does_not_redirect_to_an_external_destination(): void
    {
        $user = User::factory()->create(['password' => 'shared-password-123']);
        $this->get('/connect/login?next=//attacker.example')->assertOk();
        $this->withSession(['connect.destination' => 'https://attacker.example'])->post('/connect/login', ['email' => $user->email, 'password' => 'shared-password-123'])->assertRedirect('/connect');
    }

    public function test_guests_are_returned_to_the_connect_login_and_posted_management_is_protected(): void
    {
        $this->get('/connect')->assertRedirect('/connect/login');
        $this->postJson('/studio/connect/communities', ['name' => 'No access'])->assertUnauthorized();
    }

    public function test_connect_login_rejects_invalid_credentials_and_duplicate_registration(): void
    {
        $user = User::factory()->create();
        $this->post('/connect/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/connect/register', ['name' => 'Duplicate', 'email' => $user->email, 'password' => 'secure-password-123', 'password_confirmation' => 'secure-password-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
