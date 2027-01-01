<?php

namespace Tests\Feature;

use App\Http\Middleware\SeparatePublicSite;
use App\LandingContent;
use App\Models\User;
use App\PublicContent;
use Carbon\CarbonImmutable;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class ContentManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->seed(PublicContentSeeder::class);
    }

    public function test_import_preserves_existing_faqs_and_corrects_bible_wording_idempotently(): void
    {
        $this->assertSame(7, DB::table('content_entries')->where('kind', 'faq')->count());
        $this->seed(PublicContentSeeder::class);
        $this->assertSame(7, DB::table('content_entries')->where('kind', 'faq')->count());
        $this->get('https://cuepathlive.com/')->assertOk()->assertSee('Bible presentation is free.')->assertDontSee('deferred Bible integration');
    }

    public function test_customer_support_and_unverified_staff_cannot_write_or_preview_content(): void
    {
        $id = DB::table('content_entries')->where('kind', 'faq')->value('id');
        foreach ([null, 'support'] as $role) {
            $this->verified($role);
            $this->get('/admin/content/posts')->assertForbidden();
            $this->post('/admin/content', $this->postData())->assertForbidden();
            $this->get('/admin/content/'.$id.'/preview')->assertForbidden();
            $this->post('/admin/content/'.$id.'/publication', ['action' => 'publish', 'version' => 1])->assertForbidden();
            $this->post('/admin/content/media', [])->assertForbidden();
        }
        $staff = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($staff)->withSession(['admin_verification' => null])->postJson('/admin/content', $this->postData())->assertForbidden();
    }

    public function test_editor_can_save_and_preview_but_cannot_publish_schedule_or_unpublish(): void
    {
        $this->verified('editorial_executive');
        $id = $this->createPost();
        $this->get('/admin/content/posts')->assertOk()->assertInertia(fn (Page $page) => $page->where('canPublish', false));
        $this->get('/admin/content/'.$id.'/preview')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        foreach (['publish', 'schedule', 'unpublish'] as $action) {
            $this->post('/admin/content/'.$id.'/publication', ['action' => $action, 'version' => 1, 'publish_at' => '2028-01-01T09:00'])->assertForbidden();
        }
        $this->postJson('/admin/content', [...$this->postData(), 'slug' => 'forged-state', 'status' => 'published'])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_draft_posts_are_private_and_publishing_updates_listing_html_and_sitemap(): void
    {
        $this->verified();
        $id = $this->createPost();
        $this->get('https://cuepathlive.com/blog/first-article')->assertNotFound();
        $this->get('https://cuepathlive.com/blog')->assertDontSee('Our first article');
        $this->get('/sitemap.xml')->assertDontSee('first-article');
        $this->publication($id);
        $this->get('https://cuepathlive.com/blog/first-article')->assertOk()->assertSee('<h2>Preparation</h2>', false)->assertSee('A useful article body.');
        $this->get('https://cuepathlive.com/blog')->assertSee('Our first article');
        $this->get('/sitemap.xml')->assertSee('https://cuepathlive.com/blog/first-article', false)->assertDontSee('/admin')->assertDontSee('/output/');
    }

    public function test_saved_edits_do_not_change_published_body_metadata_or_faqs_until_published(): void
    {
        $this->verified();
        $id = $this->createPost();
        $this->publication($id);
        $this->put('/admin/content/'.$id, [...$this->postData(), 'version' => 2, 'title' => 'Unpublished new title', 'body' => 'Unpublished new body', 'meta_title' => 'Unpublished SEO'])->assertRedirect();
        $this->get('https://cuepathlive.com/blog/first-article')->assertSee('Our first article')->assertDontSee('Unpublished new body')->assertDontSee('Unpublished SEO');
        $this->get('/admin/content/'.$id.'/preview')->assertSee('Unpublished new body');
        $this->publication($id, version: 3);
        $this->get('https://cuepathlive.com/blog/first-article')->assertSee('Unpublished new body')->assertSee('Unpublished SEO');
    }

    public function test_faq_placement_order_preview_and_unpublishing_are_managed(): void
    {
        config(['customer.separate_hosts' => true]);
        $this->verified();
        $data = ['kind' => 'faq', 'title' => 'A new pricing question?', 'slug' => 'pricing-question', 'answer' => 'A precise answer.', 'placements' => ['pricing'], 'sort_order' => 0];
        $this->post('https://app.cuepathlive.com/admin/content', $data)->assertRedirect();
        $id = DB::table('content_entries')->where('slug', 'pricing-question')->value('id');
        $this->get('https://cuepathlive.com/pricing')->assertDontSee('A new pricing question?');
        $this->get('https://app.cuepathlive.com/admin/content/'.$id.'/preview')->assertOk()->assertSee('A new pricing question?');
        $this->publication($id);
        $this->get('https://cuepathlive.com/pricing')->assertSee('A new pricing question?');
        $this->get('https://cuepathlive.com/')->assertDontSee('A new pricing question?');
        $this->put('https://app.cuepathlive.com/admin/content/'.$id, [...$data, 'version' => 2, 'placements' => ['home'], 'sort_order' => 0])->assertRedirect();
        $this->get('https://cuepathlive.com/pricing')->assertSee('A new pricing question?');
        $this->publication($id, version: 3);
        $this->get('https://cuepathlive.com/pricing')->assertDontSee('A new pricing question?');
        $this->get('https://cuepathlive.com/')->assertInertia(fn (Page $page) => $page->where('faqs.0.title', 'A new pricing question?'));
        $this->publication($id, 'unpublish', 4);
        $this->get('https://cuepathlive.com/')->assertDontSee('A new pricing question?');
    }

    public function test_seo_is_escaped_in_initial_crawler_html_and_canonicals_are_restricted(): void
    {
        $this->verified();
        $id = $this->createPost(['meta_title' => 'Title "quoted" & <script>bad</script>', 'meta_description' => 'A "description" & <tag>', 'social_title' => 'A social title']);
        $this->publication($id);
        $response = $this->withHeader('User-Agent', 'Googlebot')->get('https://cuepathlive.com/blog/first-article')->assertOk();
        $response->assertSee('<title data-inertia="">Title &quot;quoted&quot; &amp; &lt;script&gt;bad&lt;/script&gt;</title>', false)
            ->assertSee('name="description" content="A &quot;description&quot; &amp; &lt;tag&gt;"', false)
            ->assertSee('rel="canonical" href="https://cuepathlive.com/blog/first-article"', false)
            ->assertSee('property="og:title" content="A social title"', false);
        foreach (['https://evil.example/blog/a', 'https://app.cuepathlive.com/admin', 'javascript:alert(1)', 'https://cuepathlive.com/output/private', 'https://cuepathlive.com/blog/a?token=private'] as $url) {
            $this->putJson('/admin/content/'.$id, [...$this->postData(), 'version' => 2, 'canonical_url' => $url])->assertUnprocessable()->assertJsonValidationErrors('canonical_url');
        }
    }

    public function test_blog_markup_cannot_execute_html_scripts_or_unsafe_links(): void
    {
        $this->verified();
        $id = $this->createPost(['body' => "## Safe heading\n\n<script>alert('x')</script>\n\n<a href=\"javascript:alert(1)\">bad</a>\n\n[bad](javascript:alert%281%29)\n\n**Useful text**"]);
        $this->publication($id);
        $this->get('https://cuepathlive.com/blog/first-article')->assertInertia(fn (Page $page) => $page
            ->where('article.body_html', fn (string $html): bool => str_contains($html, '<strong>Useful text</strong>') && ! str_contains($html, '<script') && ! str_contains($html, 'href="javascript:')));
        $this->postJson('/admin/content', [...$this->postData(), 'slug' => 'embedded-image', 'body' => '![private image](https://private.example/image)'])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_scheduling_uses_lagos_time_and_only_publishes_when_due(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-03 07:00:00', 'UTC'));
        $this->verified('editorial_manager');
        $id = $this->createPost();
        $this->post('/admin/content/'.$id.'/publication', ['action' => 'schedule', 'version' => 1, 'publish_at' => '2027-01-03T09:00'])->assertRedirect();
        $this->assertDatabaseHas('content_entries', ['id' => $id, 'status' => 'scheduled', 'scheduled_at' => '2027-01-03 08:00:00']);
        $this->artisan('content:publish-due')->assertSuccessful();
        $this->get('https://cuepathlive.com/blog/first-article')->assertNotFound();
        $this->travelTo(CarbonImmutable::parse('2027-01-03 08:01:00', 'UTC'));
        $this->artisan('content:publish-due')->assertSuccessful();
        $this->get('https://cuepathlive.com/blog/first-article')->assertOk();
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'content.publish', 'actor_id' => null]);
    }

    public function test_editing_scheduled_content_cancels_the_schedule_and_stale_actions_are_rejected(): void
    {
        $this->verified();
        $id = $this->createPost();
        $future = now()->addDays(2)->timezone('Africa/Lagos')->format('Y-m-d\TH:i');
        $this->post('/admin/content/'.$id.'/publication', ['action' => 'schedule', 'version' => 1, 'publish_at' => $future])->assertRedirect();
        $this->put('/admin/content/'.$id, [...$this->postData(), 'version' => 2, 'body' => 'Needs a new review.'])->assertRedirect();
        $this->assertDatabaseHas('content_entries', ['id' => $id, 'status' => 'draft', 'scheduled_at' => null, 'version' => 3]);
        $this->putJson('/admin/content/'.$id, [...$this->postData(), 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->postJson('/admin/content/'.$id.'/publication', ['action' => 'publish', 'version' => 2])->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->postJson('/admin/content/'.$id.'/publication', ['action' => 'schedule', 'version' => 3, 'publish_at' => '2020-01-01T00:00'])->assertUnprocessable()->assertJsonValidationErrors('publish_at');
    }

    public function test_slug_changes_create_redirects_only_after_publication_and_historical_slugs_are_reserved(): void
    {
        $this->verified();
        $id = $this->createPost();
        $this->publication($id);
        $this->put('/admin/content/'.$id, [...$this->postData(), 'version' => 2, 'slug' => 'new-article-url'])->assertRedirect();
        $this->get('https://cuepathlive.com/blog/first-article')->assertOk();
        $this->get('https://cuepathlive.com/blog/new-article-url')->assertNotFound();
        $this->postJson('/admin/content', $this->postData())->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->publication($id, version: 3);
        $this->get('https://cuepathlive.com/blog/first-article')->assertStatus(301)->assertRedirect('https://cuepathlive.com/blog/new-article-url');
        $this->postJson('/admin/content', $this->postData())->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->publication($id, 'unpublish', 4);
        $this->get('https://cuepathlive.com/blog/new-article-url')->assertNotFound();
        $this->get('https://cuepathlive.com/blog/first-article')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('new-article-url');
    }

    public function test_revisions_restore_only_the_draft_and_require_matching_entry_and_version(): void
    {
        $this->verified();
        $id = $this->createPost();
        $revision = DB::table('content_revisions')->where('entry_id', $id)->value('id');
        $this->publication($id);
        $this->put('/admin/content/'.$id, [...$this->postData(), 'version' => 2, 'title' => 'New draft'])->assertRedirect();
        $this->post('/admin/content/'.$id.'/revisions/'.$revision.'/restore', ['version' => 3])->assertRedirect();
        $this->assertSame('Our first article', json_decode(DB::table('content_entries')->find($id)->draft, true)['title']);
        $this->get('https://cuepathlive.com/blog/first-article')->assertSee('Our first article');
        $otherRevision = DB::table('content_revisions')->where('entry_id', '!=', $id)->value('id');
        $this->post('/admin/content/'.$id.'/revisions/'.$otherRevision.'/restore', ['version' => 4])->assertNotFound();
    }

    public function test_destination_metadata_uses_its_published_record_and_indexability(): void
    {
        $slug = 'docs-getting-started';
        $entry = DB::table('content_entries')->where('kind', 'page')->where('slug', $slug)->firstOrFail();
        $draft = json_decode($entry->draft, true);
        $this->verified();
        $this->get('/admin/content/'.$entry->id.'/edit')->assertInertia(fn ($page) => $page->where('draft.meta_title', $draft['meta_title'])->where('defaultCanonical', 'https://cuepathlive.com/docs/getting-started'));
        $this->put('/admin/content/'.$entry->id, [...$draft, 'kind' => 'page', 'version' => $entry->version, 'meta_title' => 'Getting started with our studio', 'indexable' => false])->assertSessionHasNoErrors();
        $this->get('https://cuepathlive.com/docs/getting-started')->assertOk()->assertDontSee('Getting started with our studio');
        $this->publication($entry->id, 'publish', $entry->version + 1);
        $this->get('https://cuepathlive.com/docs/getting-started')->assertOk()->assertSee('Getting started with our studio')->assertSee('noindex, follow');
        $this->get('https://cuepathlive.com/sitemap.xml')->assertDontSee('/docs/getting-started')->assertSee('/docs/going-live');
    }

    public function test_editorial_upload_limit_accepts_two_million_bytes_and_rejects_one_extra_byte(): void
    {
        Storage::fake('local');
        $this->verified();
        $png = file_get_contents(base_path('tests/Fixtures/sample-logo.png'));
        $limit = 2_000_000;
        $this->postJson('/admin/content/media', ['slot' => 'cover', 'image' => UploadedFile::fake()->createWithContent('image.png', str_pad($png, $limit + 1, "\0"))])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $response = $this->postJson('/admin/content/media', ['slot' => 'cover', 'image' => UploadedFile::fake()->createWithContent('image.png', str_pad($png, $limit, "\0"))])
            ->assertCreated()->assertJsonPath('slot', 'cover');
        $asset = $response->json('id');
        $this->assertDatabaseHas('editorial_assets', ['id' => $asset, 'size' => $limit]);
        $this->get('/content-media/'.$asset.'?w=480')->assertNotFound();
        $id = $this->createPost(['cover_image_id' => $asset, 'cover_image_alt' => 'Published cover']);
        $this->publication($id);
        $response = $this->get('/content-media/'.$asset.'?w=480')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/content-media/'.$asset.'?w=480', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
        $this->publication($id, 'unpublish', 2);
        $this->get('/content-media/'.$asset.'?w=480')->assertNotFound();
    }

    public function test_editorial_images_are_private_until_published_and_disappear_when_unpublished(): void
    {
        Storage::fake('local');
        $this->verified();
        $file = UploadedFile::fake()->createWithContent('cover.png', file_get_contents(base_path('tests/Fixtures/sample-logo.png')));
        $this->post('/admin/content/media', ['image' => $file, 'slot' => 'cover'])->assertRedirect();
        $asset = DB::table('editorial_assets')->first();
        $this->get('/content-media/'.$asset->id)->assertNotFound();
        $this->get('/admin/content/media/'.$asset->id)->assertOk();
        $this->postJson('/admin/content', [...$this->postData(), 'cover_image_id' => $asset->id])->assertUnprocessable()->assertJsonValidationErrors('cover_image_alt');
        $id = $this->createPost(['cover_image_id' => $asset->id, 'cover_image_alt' => 'CuePath cover']);
        $this->publication($id);
        $this->get('/content-media/'.$asset->id)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('https://cuepathlive.com/blog/first-article')->assertSee('property="og:image"', false)->assertSee('CuePath cover');
        $this->publication($id, 'unpublish', 2);
        $this->get('/content-media/'.$asset->id)->assertNotFound();
        $this->postJson('/admin/content/media', ['image' => UploadedFile::fake()->createWithContent('bad.svg', '<svg onload="alert(1)"></svg>'), 'slot' => 'cover'])->assertUnprocessable();
    }

    public function test_page_metadata_and_hero_edits_keep_draft_and_public_versions_separate(): void
    {
        $this->verified();
        $page = DB::table('content_entries')->where('kind', 'page')->where('slug', 'home')->first();
        $draft = json_decode($page->draft, true);
        $this->put('/admin/content/'.$page->id, [...$draft, 'kind' => 'page', 'version' => 1, 'hero_title' => 'A managed hero', 'meta_title' => 'Managed home SEO'])->assertRedirect();
        $this->get('https://cuepathlive.com/')->assertDontSee('A managed hero')->assertDontSee('Managed home SEO');
        $this->publication($page->id, version: 2);
        $this->get('https://cuepathlive.com/')->assertSee('A managed hero')->assertSee('Managed home SEO');
        $this->putJson('/admin/content/'.$page->id, [...$draft, 'kind' => 'page', 'version' => 3, 'slug' => 'new-home'])->assertUnprocessable();
    }

    public function test_noindex_and_canonical_overrides_are_reflected_in_html_and_sitemap(): void
    {
        $this->verified();
        $id = $this->createPost(['indexable' => false]);
        $this->publication($id);
        $this->get('https://cuepathlive.com/blog/first-article')->assertSee('content="noindex, follow"', false);
        $this->get('/sitemap.xml')->assertDontSee('first-article');
    }

    public function test_public_host_separation_robots_and_canonical_path_redirects(): void
    {
        config(['customer.separate_hosts' => true]);
        $this->get('https://app.cuepathlive.com/blog')->assertRedirect('https://cuepathlive.com/blog');
        $this->get('https://cuepathlive.com/blog')->assertOk();
        $this->get('https://www.cuepathlive.com/blog')->assertStatus(301)->assertRedirect('https://cuepathlive.com/blog');
        $request = Request::create('https://cuepathlive.com/blog/');
        $redirect = app(SeparatePublicSite::class)->handle($request, fn () => response('Unnormalised path'));
        $this->assertSame(301, $redirect->getStatusCode());
        $this->assertSame('https://cuepathlive.com/blog', $redirect->headers->get('Location'));
        $this->get('https://app.cuepathlive.com/robots.txt')->assertSee('Disallow: /');
        $this->get('https://cuepathlive.com/robots.txt')->assertSee('https://cuepathlive.com/sitemap.xml');
        $this->post('https://cuepathlive.com/admin/content', $this->postData())->assertNotFound();
    }

    public function test_blog_listing_is_paginated_and_scheduled_edits_preserve_the_public_version(): void
    {
        $this->verified();
        for ($number = 1; $number <= 10; $number++) {
            $id = $this->createPost(['slug' => 'article-'.$number, 'title' => 'Article '.$number]);
            $this->publication($id);
        }
        $this->get('https://cuepathlive.com/blog')->assertInertia(fn (Page $page) => $page->has('articles.data', 9)->where('articles.total', 10));
        $this->get('https://cuepathlive.com/blog?page=2')->assertInertia(fn (Page $page) => $page->has('articles.data', 1)->where('seo.canonical', 'https://cuepathlive.com/blog?page=2'));
        $this->put('/admin/content/'.$id, [...$this->postData(), 'slug' => 'article-10', 'version' => 2, 'body' => 'A scheduled replacement.'])->assertRedirect();
        $this->post('/admin/content/'.$id.'/publication', ['action' => 'schedule', 'version' => 3, 'publish_at' => now()->addDay()->timezone('Africa/Lagos')->format('Y-m-d\TH:i')])->assertRedirect();
        $this->get('https://cuepathlive.com/blog/article-10')->assertSee('A useful article body.')->assertDontSee('A scheduled replacement.');
    }

    public function test_json_image_upload_returns_a_private_preview_for_each_editor_slot_without_saving_content(): void
    {
        Storage::fake('local');
        $this->verified('editorial_executive');
        $before = DB::table('content_entries')->orderBy('id')->get(['draft', 'published', 'version'])->toJson();
        $targets = [
            ['slot' => 'cover'], ['slot' => 'social'],
            ['slot' => 'body', 'block_id' => (string) Str::uuid()],
            ['slot' => 'auth', 'auth_key' => 'scripture'],
        ];
        foreach (app(LandingContent::class)->imageKeys() as $key) {
            $targets[] = ['slot' => 'landing', 'landing_key' => $key];
        }
        foreach ($targets as $target) {
            $this->travel(4)->seconds();
            $response = $this->post('/admin/content/media', [...$target, 'image' => UploadedFile::fake()->image('replacement.png')], ['Accept' => 'application/json'])
                ->assertCreated()->assertJson($target);
            $this->get($response->json('url'))->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->get('/content-media/'.$response->json('id'))->assertNotFound();
        }
        $this->assertSame($before, DB::table('content_entries')->orderBy('id')->get(['draft', 'published', 'version'])->toJson());
    }

    public function test_landing_copy_and_images_follow_the_draft_preview_publish_workflow(): void
    {
        Storage::fake('local');
        $this->verified();
        $entry = DB::table('content_entries')->where('kind', 'page')->where('slug', 'home')->first();
        $draft = json_decode($entry->draft, true);
        $this->get('/admin/content/'.$entry->id.'/edit')->assertInertia(fn (Page $page) => $page
            ->where('draft.landing_copy.demo_tab_4', 'Media')->has('draft.landing_images.hero_image_1'));
        $this->post('/admin/content/media', ['image' => UploadedFile::fake()->image('replacement.png'), 'slot' => 'landing', 'landing_key' => 'demo_screen_4'])
            ->assertRedirect()->assertSessionHas('editorial_upload.landing_key', 'demo_screen_4');
        $asset = DB::table('editorial_assets')->first();
        $data = [...$draft, 'kind' => 'page', 'version' => $entry->version,
            'landing_copy' => ['demo_1' => 'Our updated demo heading', 'demo_tab_4' => 'New media label'],
            'landing_images' => ['demo_screen_4' => ['asset_id' => $asset->id, 'alt' => 'Our replacement media screen']]];
        $this->put('/admin/content/'.$entry->id, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->get('https://cuepathlive.com/')->assertInertia(fn (Page $page) => $page->where('content.landing_copy.demo_tab_4', 'Media'));
        $this->get(app(PublicContent::class)->assetUrl($asset->id))->assertNotFound();
        $this->get('/admin/content/'.$entry->id.'/preview')->assertInertia(fn (Page $page) => $page
            ->where('content.landing_copy.demo_1', 'Our updated demo heading')
            ->where('content.landing_images.demo_screen_4.url', app(PublicContent::class)->assetUrl($asset->id, true)));
        $version = DB::table('content_entries')->where('id', $entry->id)->value('version');
        $this->publication($entry->id, version: $version);
        $this->get('https://cuepathlive.com/')->assertInertia(fn (Page $page) => $page
            ->where('content.landing_copy.demo_tab_4', 'New media label')
            ->where('content.landing_images.demo_screen_4.url', app(PublicContent::class)->assetUrl($asset->id)));
        $this->get(app(PublicContent::class)->assetUrl($asset->id))->assertOk();
        $version = DB::table('content_entries')->where('id', $entry->id)->value('version');
        $this->putJson('/admin/content/'.$entry->id, [...$data, 'version' => $version, 'landing_copy' => ['unknown_field' => 'Rejected']])
            ->assertUnprocessable()->assertJsonValidationErrors('landing_copy');
        $this->putJson('/admin/content/'.$entry->id, [...$data, 'version' => $version,
            'landing_images' => ['demo_screen_4' => ['asset_id' => $asset->id, 'alt' => '']]])
            ->assertUnprocessable()->assertJsonValidationErrors('landing_images.demo_screen_4.alt');
        Storage::disk('local')->delete($asset->path);
        $this->putJson('/admin/content/'.$entry->id, [...$data, 'version' => $version])
            ->assertUnprocessable()->assertJsonValidationErrors('landing_images.demo_screen_4.asset_id');
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function postData(array $overrides = []): array
    {
        return ['kind' => 'post', 'title' => 'Our first article', 'slug' => 'first-article', 'excerpt' => 'A short introduction.',
            'body' => "## Preparation\n\nA useful article body.", 'author' => 'CuePath Team',
            'meta_title' => 'Our first article · CuePath', 'meta_description' => 'A useful description.', 'canonical_url' => '',
            'indexable' => true, 'follow_links' => true, 'social_title' => '', 'social_description' => '',
            'cover_image_id' => null, 'cover_image_alt' => '', 'social_image_id' => null, 'social_image_alt' => '', ...$overrides];
    }

    /** @param array<string, mixed> $overrides */
    private function createPost(array $overrides = []): int
    {
        $data = $this->postData($overrides);
        $this->post('/admin/content', $data)->assertRedirect();

        return (int) DB::table('content_entries')->where('kind', 'post')->where('slug', $data['slug'])->value('id');
    }

    private function publication(int $id, string $action = 'publish', int $version = 1): void
    {
        $this->post('https://app.cuepathlive.com/admin/content/'.$id.'/publication', ['action' => $action, 'version' => $version])->assertRedirect();
    }

    private function verified(?string $role = 'administrator'): static
    {
        $user = User::factory()->create(['staff_role' => $role]);

        return $this->actingAs($user)->withSession(['admin_verification' => ['user_id' => $user->id, 'version' => $user->staff_access_version, 'verified_at' => now()->timestamp]]);
    }
}
