<?php

namespace Tests\Feature;

use App\Models\GraphicItem;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Notification::fake();
    }

    private function credentials(): array
    {
        return ['name' => 'New customer', 'email' => 'NEW@example.test', 'password' => 'A-strong-password-123', 'password_confirmation' => 'A-strong-password-123'];
    }

    public function test_signup_verifies_email_before_creating_an_isolated_workspace(): void
    {
        config(['billing.trial_signups' => true]);
        $existing = User::factory()->create();
        $state = StudioState::forUser($existing);
        $item = GraphicItem::factory()->create(['user_id' => $existing->id]);
        $this->post('/register', [...$this->credentials(), 'account_owner_id' => $existing->id, 'onboarding_required' => false])->assertRedirect('/verify-email');
        $customer = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($customer);
        $this->assertTrue($customer->trial_eligible);
        $this->assertNull($customer->trial_started_at);
        $this->assertTrue($customer->onboarding_required);
        $this->assertNull($customer->account_owner_id);
        $this->assertNull($customer->email_verified_at);
        $this->assertTrue(Hash::check('A-strong-password-123', $customer->password));
        Notification::assertSentTo($customer, VerifyEmail::class);
        $this->get('/')->assertRedirect('/verify-email');
        $this->getJson('/studio/library')->assertRedirect('/verify-email');
        $this->post('/onboarding', ['workspace_name' => 'My team'])->assertRedirect('/verify-email');
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $customer->id, 'hash' => sha1($customer->email)], absolute: false);
        $this->get($url)->assertRedirect('/onboarding');
        $this->get('/')->assertRedirect('/onboarding');
        $this->post('/onboarding', ['workspace_name' => 'New team'])->assertRedirect('/companion');
        $customer->refresh();
        $this->assertFalse($customer->onboarding_required);
        $this->assertSame('New team', $customer->workspace_name);
        $newState = StudioState::where('user_id', $customer->id)->firstOrFail();
        $this->assertNotSame($state->output_token, $newState->output_token);
        $this->assertSame('New team', $newState->branding['name']);
        $this->assertNull($newState->snapshot);
        $this->getJson('/studio/library')->assertOk()->assertJsonCount(0, 'items')->assertJsonCount(0, 'logos');
        $this->deleteJson('/studio/items/'.$item->id)->assertNotFound();
        $this->post('/onboarding', ['workspace_name' => 'Do not overwrite'])->assertRedirect('/companion');
        $this->assertSame('New team', $customer->fresh()->workspace_name);
        $this->assertSame($state->output_token, $state->fresh()->output_token);
    }

    public function test_verification_requires_the_right_user_and_an_unexpired_signed_link(): void
    {
        $customer = User::factory()->unverified()->create(['onboarding_required' => true]);
        $this->actingAs($customer);
        $params = ['id' => $customer->id, 'hash' => sha1($customer->email)];
        $this->get('/verify-email/'.$customer->id.'/'.$params['hash'])->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->subMinute(), $params, absolute: false))->assertForbidden();
        $other = User::factory()->unverified()->create();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinute(), ['id' => $other->id, 'hash' => sha1($other->email)], absolute: false))->assertForbidden();
        $this->post('/email/verification-notification')->assertSessionHas('status');
        Notification::assertSentTo($customer, VerifyEmail::class);
        $this->assertFalse($customer->fresh()->hasVerifiedEmail());
    }

    public function test_registration_validation_and_existing_legacy_accounts_are_preserved(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'existing@example.test']);
        $this->post('/register', [...$this->credentials(), 'password' => 'short'])->assertSessionHasErrors('password');
        $this->post('/register', [...$this->credentials(), 'email' => 'EXISTING@example.test'])->assertSessionHasErrors('email');
        $this->actingAs($owner)->get('/')->assertOk();
        $this->get('/register')->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_customer_without_companion_access_lands_in_studio(): void
    {
        config(['billing.enforce' => true]);
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
    }

    public function test_password_recovery_uses_a_single_use_token_and_a_generic_response(): void
    {
        $user = User::factory()->create(['email' => 'customer@example.test']);
        $this->post('/forgot-password', ['email' => 'CUSTOMER@example.test'])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);
        $knownStatus = session('status');
        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertSessionHas('status', $knownStatus);
        $token = Password::createToken($user);
        $body = ['email' => $user->email, 'token' => $token, 'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345'];
        $this->post('/reset-password', [...$body, 'token' => 'incorrect'])->assertSessionHasErrors('email');
        $this->post('/reset-password', $body)->assertRedirect('/login')->assertSessionHas('status');
        $this->assertGuest();
        $this->assertTrue(Hash::check('New-password-12345', $user->fresh()->password));
        $this->post('/reset-password', $body)->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'CUSTOMER@example.test', 'password' => 'New-password-12345'])->assertRedirect('/companion');
    }

    public function test_inactive_accounts_cannot_use_recovery_and_expired_tokens_are_rejected(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $this->post('/forgot-password', ['email' => $inactive->email])->assertSessionHas('status');
        Notification::assertNothingSent();
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'New-password-12345', 'password_confirmation' => 'New-password-12345'])->assertSessionHasErrors('email');
    }

    public function test_auth_screens_and_notification_links_use_the_configured_app_domain(): void
    {
        foreach (['/register' => 'register', '/forgot-password' => 'forgot', '/login' => 'login'] as $url => $mode) {
            $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->component('Auth')->where('mode', $mode)->etc());
        }
        config(['app.url' => 'https://app.cuepathlive.com']);
        $user = User::factory()->unverified()->create();
        $this->assertStringStartsWith('https://app.cuepathlive.com/verify-email/', (new VerifyEmail)->toMail($user)->actionUrl);
        $this->assertStringStartsWith('https://app.cuepathlive.com/reset-password/', (new ResetPassword('test-token'))->toMail($user)->actionUrl);
    }
}
