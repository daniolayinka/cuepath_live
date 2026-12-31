<?php

namespace Tests\Feature;

use App\ArticleBody;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ArticleBodyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['staff_role' => 'administrator']);
        $this->actingAs($user)->withSession(['admin_verification' => ['user_id' => $user->id, 'version' => 0, 'verified_at' => now()->timestamp]]);
    }

    public function test_visual_blocks_save_publish_preview_and_keep_rich_formatting(): void
    {
        $data = $this->data([
            $this->block('heading', ['html' => 'A heading']),
            $this->block('paragraph', ['html' => '<strong>Bold</strong> and <em>italic</em>. <a href="https://example.com">Read more</a>']),
            $this->block('bullets', ['html' => 'First<br>Second']),
        ]);
        $this->post('/admin/content', $data)->assertRedirect();
        $id = DB::table('content_entries')->where('slug', 'visual-article')->value('id');
        $this->get('/admin/content/'.$id.'/preview')->assertSee('<h2>A heading</h2>', false)->assertSee('<strong>Bold</strong>', false)->assertSee('<li>First</li><li>Second</li>', false);
        $this->post('/admin/content/'.$id.'/publication', ['action' => 'publish', 'version' => 1])->assertRedirect();
        $this->get('https://cuepathlive.com/blog/visual-article')->assertOk()->assertSee('<h2>A heading</h2>', false)->assertSee('property="og:type" content="article"', false);
    }

    #[TestWith(['privacy-policy'])]
    #[TestWith(['terms-of-service'])]
    public function test_legal_page_can_edit_publish_and_restore_the_original_text(string $slug): void
    {
        $policy = [...$this->data([$this->block('paragraph', ['html' => 'Original policy'])]), 'slug' => $slug];
        $this->post('/admin/content', $policy)->assertSessionHasNoErrors();
        $entry = DB::table('content_entries')->where('slug', $slug);
        $id = (clone $entry)->value('id');
        $url = '/admin/content/'.$id;
        $this->post($url.'/publication', ['action' => 'publish', 'version' => 1])->assertSessionHasNoErrors();
        $entry->update(['kind' => 'page']);
        $update = [...$policy, 'kind' => 'page', 'version' => 2, 'body_blocks' => [$this->block('paragraph', ['html' => 'Revised policy'])]];
        unset($update['author'], $update['excerpt']);
        $this->put($url, $update)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringContainsString('Original policy', (clone $entry)->value('published'));
        $this->get($url.'/preview')->assertInertia(fn (Page $page) => $page->component('LegalPage', false)->where('preview', true)->where('content.body_html', '<p>Revised policy</p>'));
        $this->post($url.'/publication', ['action' => 'publish', 'version' => 3])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Revised policy', (clone $entry)->value('published'));
        $firstRevision = DB::table('content_revisions')->where('entry_id', $id)->orderBy('id')->value('id');
        $this->post($url.'/revisions/'.$firstRevision.'/restore', ['version' => 4])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringContainsString('Original policy', (clone $entry)->value('draft'));
        $this->assertSame('page', (clone $entry)->value('kind'));
    }

    public function test_iframe_blocks_drop_srcdoc_scripts_handlers_and_unsafe_permissions(): void
    {
        $data = $this->data([$this->block('embed', ['embed_code' => '<div><iframe src="https://www.youtube-nocookie.com/embed/demo" srcdoc="<script>alert(1)</script>" onload="bad()" allow="camera; microphone" height="600"></iframe><script>bad()</script></div>', 'title' => 'Event video', 'height' => 600])]);
        $this->post('/admin/content', $data)->assertRedirect();
        $entry = DB::table('content_entries')->where('slug', 'visual-article')->first();
        $this->assertStringNotContainsString('srcdoc', $entry->draft);
        $this->assertStringNotContainsString('onload', $entry->draft);
        $this->get('/admin/content/'.$entry->id.'/preview')->assertInertia(fn (Page $page) => $page->where('article.body_html', fn (string $html): bool => str_contains($html, 'sandbox="allow-scripts allow-same-origin allow-forms allow-presentation"') && str_contains($html, 'height="600"') && ! str_contains($html, 'srcdoc') && ! str_contains($html, 'onload') && ! str_contains($html, '<script') && ! str_contains($html, 'camera')));
    }

    public function test_embed_validation_rejects_script_schemes_own_origin_unapproved_hosts_and_multiple_frames(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,bad', 'http://www.youtube.com/embed/a', 'https://app.cuepathlive.com/admin', 'https://cuepathlive.com/', 'https://127.0.0.1/', 'https://www.youtube.com.evil.example/embed/a', 'https://www.youtube.com/watch?v=a'] as $url) {
            $this->postJson('/admin/content', $this->data([$this->block('embed', ['embed_code' => '<iframe src="'.$url.'"></iframe>'])]))->assertUnprocessable()->assertJsonValidationErrors('body_blocks.0.embed_code');
        }
        foreach (['<script src="https://example.com/embed.js"></script>', '<iframe src="https://player.vimeo.com/video/1"></iframe><iframe src="https://player.vimeo.com/video/2"></iframe>'] as $code) {
            $this->postJson('/admin/content', $this->data([$this->block('embed', ['embed_code' => $code])]))->assertUnprocessable()->assertJsonValidationErrors('body_blocks.0.embed_code');
        }
    }

    public function test_rich_text_never_executes_pasted_html(): void
    {
        $html = app(ArticleBody::class)->richHtml('<p onclick="bad()">Hello <b>world</b><img src=x onerror=bad()><script>bad()</script><svg onload=bad()></svg><a href="javascript:bad()">Bad link</a><iframe src="https://player.vimeo.com/video/1"></iframe></p>');
        $this->assertStringContainsString('<strong>world</strong>', $html);
        foreach (['onclick', 'onerror', '<script', '<svg', '<iframe', 'javascript:', '<img'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $html);
        }
        $this->postJson('/admin/content', $this->data([$this->block('paragraph', ['html' => '<script>bad()</script>'])]))->assertUnprocessable()->assertJsonValidationErrors('body_blocks');
    }

    public function test_inline_editorial_images_use_the_same_publication_boundary_as_cover_images(): void
    {
        Storage::fake('local');
        $blockId = Str::uuid()->toString();
        $this->post('/admin/content/media', ['slot' => 'body', 'block_id' => $blockId,
            'image' => UploadedFile::fake()->createWithContent('inline.png', file_get_contents(base_path('tests/Fixtures/sample-logo.png')))])->assertRedirect();
        $asset = DB::table('editorial_assets')->first();
        $this->get('/content-media/'.$asset->id)->assertNotFound();
        $this->post('/admin/content', $this->data([['id' => $blockId, 'type' => 'image', 'asset_id' => $asset->id, 'alt' => 'Inline image', 'caption' => 'A useful caption.']]))->assertRedirect();
        $id = DB::table('content_entries')->where('slug', 'visual-article')->value('id');
        $this->post('/admin/content/'.$id.'/publication', ['action' => 'publish', 'version' => 1])->assertRedirect();
        $this->get('/content-media/'.$asset->id)->assertOk();
        $this->get('https://cuepathlive.com/blog/visual-article')->assertSee('<figcaption>A useful caption.</figcaption>', false);
        $this->post('/admin/content/'.$id.'/publication', ['action' => 'unpublish', 'version' => 2])->assertRedirect();
        $this->get('/content-media/'.$asset->id)->assertNotFound();
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function block(string $type, array $data): array
    {
        return ['id' => Str::uuid()->toString(), 'type' => $type, ...$data];
    }

    /** @param array<int, array<string, mixed>> $blocks @return array<string, mixed> */
    private function data(array $blocks): array
    {
        return ['kind' => 'post', 'title' => 'A visual article', 'slug' => 'visual-article', 'excerpt' => 'An introduction.', 'author' => 'CuePath Team',
            'body_format' => 'blocks', 'body_blocks' => $blocks, 'indexable' => true, 'follow_links' => true];
    }
}
