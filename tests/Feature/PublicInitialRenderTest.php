<?php

namespace Tests\Feature;

use Database\Seeders\PublicContentSeeder;
use Tests\TestCase;

class PublicInitialRenderTest extends TestCase
{
    public function test_initial_public_html_keeps_plain_fallback_inside_noscript(): void
    {
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->seed(PublicContentSeeder::class);
        $html = $this->get('https://cuepathlive.com/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<noscript>.*?<main class="public-fallback".*?</main>.*?</noscript>~s', $html);
        $withoutNoscript = preg_replace('~<noscript>.*?</noscript>~s', '', $html);
        $this->assertStringNotContainsString('class="public-fallback"', $withoutNoscript);
        $this->assertStringContainsString('Loading CuePath…', $withoutNoscript);
        $this->assertStringContainsString('data-page="app"', $withoutNoscript);
        $this->assertStringContainsString('background:var(--cuepath-navy)', $withoutNoscript);
    }
}
