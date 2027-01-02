<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['services.google' => ['client_id' => 'test-id', 'client_secret' => 'test-secret', 'redirect' => 'https://app.cuepathlive.com/auth/google/callback']]);
        Http::preventStrayRequests();
        Notification::fake();
    }

    private function pending(): array
    {
        return ['state' => str_repeat('s', 64), 'verifier' => str_repeat('v', 96), 'created_at' => now()->timestamp];
    }

    private function fakeProfile(array $overrides = []): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-access']),
            'openidconnect.googleapis.com/v1/userinfo' => Http::response([...['sub' => 'google-123', 'email' => 'customer@gmail.com', 'email_verified' => true, 'name' => 'Google customer'], ...$overrides]),
        ]);
    }

    public function test_google_redirect_uses_state_pkce_and_only_identity_scopes(): void
    {
        $response = $this->get('/auth/google')->assertRedirect();
        $parts = parse_url($response->headers->get('Location'));
        $this->assertSame('accounts.google.com', $parts['host']);
        parse_str($parts['query'], $query);
        $this->assertSame('openid email profile', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(session('google_oauth.state'), $query['state']);
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', session('google_oauth.verifier'), true)), '+/', '-_'), '='), $query['code_challenge']);
    }

    public function test_google_creates_verified_customers_and_reuses_the_provider_subject(): void
    {
        config(['billing.trial_signups' => true]);
        $profile = ['sub' => 'google-123', 'email' => 'customer@gmail.com', 'email_verified' => true, 'name' => 'Google customer'];
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-access']),
            'openidconnect.googleapis.com/v1/userinfo' => Http::sequence()
                ->push([...$profile, 'picture' => 'https://lh3.googleusercontent.com/example'])
                ->push([...$profile, 'email' => 'renamed@gmail.com', 'picture' => 'https://lh3.googleusercontent.com/updated']),
        ]);
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertRedirect('/onboarding');
        $user = User::where('google_id', 'google-123')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('https://lh3.googleusercontent.com/example', $user->profilePhotoUrl());
        $this->assertTrue($user->trial_eligible);
        $this->assertNull($user->trial_started_at);
        $this->assertTrue($user->onboarding_required);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertNull($user->account_owner_id);
        $this->assertFalse(session()->has('google_oauth'));
        $this->post('/logout');
        $user->profile_photo_path = 'profile-photos/custom.png';
        $user->save();
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertRedirect('/onboarding');
        $this->assertSame(1, User::count());
        $this->assertSame('https://lh3.googleusercontent.com/updated', $user->fresh()->google_photo_url);
        $this->assertStringStartsWith('/profile/photo?', $user->fresh()->profilePhotoUrl());
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token' && $request['code_verifier'] === str_repeat('v', 96));
    }

    public function test_third_party_email_requires_our_own_verification(): void
    {
        $this->fakeProfile(['email' => 'person@example.test']);
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertRedirect('/verify-email');
        $user = User::firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_oauth_cannot_link_to_an_existing_email_or_sign_in_an_inactive_user(): void
    {
        $user = User::factory()->create(['email' => 'customer@gmail.com']);
        $this->fakeProfile();
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertRedirect('/login')->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
        $user->google_id = 'google-123';
        $user->is_active = false;
        $user->save();
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertRedirect('/login')->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_wrong_expired_cancelled_and_replayed_states_are_rejected_without_network_calls(): void
    {
        foreach (['wrong', str_repeat('s', 64)] as $state) {
            $pending = $this->pending();
            if ($state !== 'wrong') {
                $pending['created_at'] = now()->subMinutes(11)->timestamp;
            }
            $this->withSession(['google_oauth' => $pending])->get('/auth/google/callback?state='.$state.'&code=valid')->assertSessionHasErrors('google');
        }
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&error=access_denied')->assertSessionHasErrors('google');
        $this->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertSessionHasErrors('google');
        Http::assertNothingSent();
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_unverified_identity_and_provider_failure_do_not_create_accounts(): void
    {
        $this->fakeProfile(['email_verified' => false]);
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertSessionHasErrors('google');
        Http::fake(['oauth2.googleapis.com/token' => Http::response([], 503)]);
        $this->withSession(['google_oauth' => $this->pending()])->get('/auth/google/callback?state='.str_repeat('s', 64).'&code=valid')->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_local_test_domain_enters_oauth_on_the_approved_localhost_origin(): void
    {
        config(['app.env' => 'local', 'services.google.redirect' => 'http://localhost:8097/auth/google/callback']);
        $this->get('https://cuepath.test/auth/google')->assertRedirect('http://localhost:8097/auth/google');
        $this->assertFalse(session()->has('google_oauth'));
        $response = $this->get('http://localhost:8097/auth/google')->assertRedirect();
        $this->assertSame('accounts.google.com', parse_url($response->headers->get('Location'), PHP_URL_HOST));
        $this->assertTrue(session()->has('google_oauth'));
        Http::assertNothingSent();
    }

    public function test_google_routes_are_unavailable_without_credentials(): void
    {
        config(['services.google.client_secret' => null]);
        $this->get('/auth/google')->assertNotFound();
        $this->get('/auth/google/callback')->assertNotFound();
        Http::assertNothingSent();
    }
}
