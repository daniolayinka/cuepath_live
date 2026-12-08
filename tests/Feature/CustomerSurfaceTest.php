<?php

namespace Tests\Feature;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class CustomerSurfaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['customer.separate_hosts' => true, 'customer.public_url' => 'https://cuepathlive.com', 'customer.app_url' => 'https://app.cuepathlive.com']);
    }

    public function test_public_home_and_features_do_not_open_the_studio(): void
    {
        $this->get('https://cuepathlive.com/')->assertOk()->assertInertia(fn (Page $page) => $page->component('PublicSite')->where('appUrl', 'https://app.cuepathlive.com')->etc());
        $this->get('https://cuepathlive.com/features')->assertOk()->assertInertia(fn (Page $page) => $page->component('PublicSite')->where('page', 'features')->etc());
        $this->get('https://cuepathlive.com/pricing')->assertOk()->assertInertia(fn (Page $page) => $page->component('Billing')->where('authenticated', false)->where('appUrl', 'https://app.cuepathlive.com')->etc());
    }

    public function test_app_actions_and_public_content_stay_on_their_respective_hosts(): void
    {
        $this->get('https://cuepathlive.com/register')->assertRedirect('https://app.cuepathlive.com/register');
        $this->get('https://cuepathlive.com/companion')->assertRedirect('https://app.cuepathlive.com/companion');
        $this->postJson('https://cuepathlive.com/studio/items', [])->assertNotFound();
        $this->get('https://app.cuepathlive.com/features')->assertRedirect('https://cuepathlive.com/features');
        $this->get('https://app.cuepathlive.com/pricing')->assertRedirect('https://cuepathlive.com/pricing');
        $this->get('https://unknown.example/features')->assertNotFound();
    }

    public function test_authenticated_users_see_public_pages_on_public_host_and_studio_on_app_host(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('https://cuepathlive.com/')->assertInertia(fn (Page $page) => $page->component('PublicSite'));
        $this->get('https://cuepathlive.com/pricing')->assertInertia(fn (Page $page) => $page->component('Billing')->where('authenticated', false)->etc());
        $this->get('https://app.cuepathlive.com/')->assertInertia(fn (Page $page) => $page->component('Studio')->etc());
    }

    public function test_local_google_callback_origin_can_complete_sign_in_without_a_redirect_loop(): void
    {
        config(['app.env' => 'local', 'services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret', 'services.google.redirect' => 'http://localhost:8097/auth/google/callback']);
        $this->get('https://app.cuepathlive.com/auth/google')->assertRedirect('http://localhost:8097/auth/google');
        $response = $this->get('http://localhost:8097/auth/google')->assertRedirect();
        $this->assertSame('accounts.google.com', parse_url($response->headers->get('Location'), PHP_URL_HOST));
        $this->assertNotEmpty(session('google_oauth.state'));
        $this->get('http://localhost:8098/auth/google')->assertNotFound();
    }

    public function test_production_does_not_accept_the_local_google_bridge_origin(): void
    {
        config(['app.env' => 'production', 'services.google.redirect' => 'http://localhost:8097/auth/google/callback']);
        $this->get('http://localhost:8097/login')->assertNotFound();
    }
}
