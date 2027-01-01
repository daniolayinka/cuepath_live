<?php

namespace Tests\Feature;

use App\AuthPresentation;
use App\Models\User;
use App\PublicContent;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use stdClass;
use Tests\TestCase;

class AuthPresentationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->seed(PublicContentSeeder::class);
        Storage::fake('local');
    }

    public function test_draft_images_are_private_and_preview_has_no_authentication_actions(): void
    {
        $this->staff();
        $asset = $this->upload();
        $this->save(['scripture' => ['asset_id' => $asset->id, 'alt' => 'Scripture in Preview and Live']]);
        $entry = $this->entry();
        $this->get(app(PublicContent::class)->assetUrl($asset->id))->assertNotFound();
        $this->get('/admin/content/'.$entry->id.'/preview')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Page $page) => $page->component('Auth')->where('presentationPreview', true)->where('googleEnabled', false)
                ->where('mode', 'login')->where('authPresentation.images.scripture.url', app(PublicContent::class)->assetUrl($asset->id, true))
                ->where('backUrl', route('admin.content.edit', ['entry' => $entry->id]))->missing('token')->missing('email'));
        $this->get(app(PublicContent::class)->assetUrl($asset->id, true))->assertOk();
        $this->post('/logout');
        $this->get('/login')->assertInertia(fn (Page $page) => $page->missing('authPresentation.images.scripture'));
        $this->get('/admin/content/'.$entry->id.'/preview')->assertRedirect('/login');
        $this->get(app(PublicContent::class)->assetUrl($asset->id, true))->assertRedirect('/login');
    }

    public function test_publishing_exposes_only_urls_and_alt_for_all_seven_scenarios_and_reset_revokes_access(): void
    {
        $this->staff();
        $asset = $this->upload();
        $images = [];
        foreach (AuthPresentation::SLOTS as $slot => $label) {
            $images[$slot] = ['asset_id' => $asset->id, 'alt' => $label.' capture'];
        }
        $this->save($images);
        $this->publish();
        $url = app(PublicContent::class)->assetUrl($asset->id);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/sitemap.xml')->assertDontSee(AuthPresentation::SLUG);
        $this->post('/logout');
        foreach (['/login', '/register', '/forgot-password', '/reset-password/sample-token'] as $path) {
            $this->get($path)->assertOk()->assertInertia(function (Page $page) use ($url): void {
                $page->component('Auth')->has('authPresentation.images', 7);
                foreach (AuthPresentation::SLOTS as $slot => $label) {
                    $page->where('authPresentation.images.'.$slot, ['url' => $url, 'alt' => $label.' capture']);
                }
            });
        }
        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get('/verify-email')->assertInertia(fn (Page $page) => $page->where('authPresentation.images.lyrics.url', $url));
        $this->actingAs(User::factory()->create(['onboarding_required' => true]))->get('/onboarding')
            ->assertInertia(fn (Page $page) => $page->where('authPresentation.images.audio_input.url', $url));
        $this->staff();
        $this->save([]);
        $this->assertArrayHasKey('scripture', (array) app(AuthPresentation::class)->published()['images']);
        $this->publish();
        $this->assertSame([], (array) app(AuthPresentation::class)->published()['images']);
        $this->get($url)->assertNotFound();
    }

    public function test_unknown_slots_missing_assets_and_empty_alt_are_rejected(): void
    {
        $this->staff();
        $asset = $this->upload();
        $entry = $this->entry();
        foreach ([
            [['unapproved' => ['asset_id' => $asset->id, 'alt' => 'A capture']], 'auth_images'],
            [['scripture' => ['asset_id' => (string) Str::uuid(), 'alt' => 'A capture']], 'auth_images.scripture.asset_id'],
            [['scripture' => ['asset_id' => $asset->id, 'alt' => ' ']], 'auth_images.scripture.alt'],
        ] as [$images, $field]) {
            $this->putJson('/admin/content/'.$entry->id, $this->data($images))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        Storage::disk('local')->delete($asset->path);
        $this->putJson('/admin/content/'.$entry->id, $this->data(['scripture' => ['asset_id' => $asset->id, 'alt' => 'A capture']]))
            ->assertUnprocessable()->assertJsonValidationErrors('auth_images.scripture.asset_id');
        $this->postJson('/admin/content/media', ['slot' => 'auth', 'auth_key' => 'unapproved', 'image' => UploadedFile::fake()->image('capture.png')])
            ->assertUnprocessable()->assertJsonValidationErrors('auth_key');
        $this->postJson('/admin/content/media', ['slot' => 'auth', 'auth_key' => 'scripture', 'image' => UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_missing_file_blocks_publication_and_unpublishing_restores_defaults(): void
    {
        $this->staff();
        $asset = $this->upload();
        $this->save(['remote_link' => ['asset_id' => $asset->id, 'alt' => 'A remote input']]);
        Storage::disk('local')->delete($asset->path);
        $entry = $this->entry();
        $this->postJson('/admin/content/'.$entry->id.'/publication', ['action' => 'publish', 'version' => $entry->version])
            ->assertUnprocessable()->assertJsonValidationErrors('auth_images.remote_link.asset_id');
        Storage::disk('local')->put($asset->path, 'restored test image');
        $this->publish();
        $this->assertArrayHasKey('remote_link', (array) app(AuthPresentation::class)->published()['images']);
        Storage::disk('local')->delete($asset->path);
        $this->assertSame([], (array) app(AuthPresentation::class)->published()['images']);
        Storage::disk('local')->put($asset->path, 'restored test image');
        $this->publish('unpublish');
        $this->assertSame([], (array) app(AuthPresentation::class)->published()['images']);
        $this->get(app(PublicContent::class)->assetUrl($asset->id))->assertNotFound();
    }

    public function test_internal_page_key_and_noindex_contract_cannot_be_changed(): void
    {
        $this->staff();
        $entry = $this->entry();
        $this->putJson('/admin/content/'.$entry->id, [...$this->data([]), 'slug' => 'renamed-auth'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->putJson('/admin/content/'.$entry->id, [...$this->data([]), 'indexable' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('indexable');
        $this->assertSame(AuthPresentation::SLUG, $this->entry()->slug);
    }

    public function test_role_boundaries_and_seed_import_preserve_existing_content(): void
    {
        $this->staff('editorial_executive');
        $entry = $this->entry();
        $home = DB::table('content_entries')->where('kind', 'page')->where('slug', 'home')->first();
        $this->get('/admin/content/pages')->assertInertia(fn (Page $page) => $page->where('records.total', 5 + count(PublicContent::destinationPaths())));
        $this->get('/admin/content/'.$entry->id.'/edit')->assertInertia(fn (Page $page) => $page->has('draft.auth_images', 7)->has('authImageSlots', 7));
        $this->save([]);
        $entry = $this->entry();
        $this->post('/admin/content/'.$entry->id.'/publication', ['action' => 'publish', 'version' => $entry->version])->assertForbidden();
        $this->seed(PublicContentSeeder::class);
        $this->assertSame($entry->draft, $this->entry()->draft);
        $this->assertSame($home->draft, DB::table('content_entries')->find($home->id)->draft);
        $this->assertSame(1, DB::table('content_entries')->where('kind', 'page')->where('slug', AuthPresentation::SLUG)->count());
        $this->staff('support');
        $this->get('/admin/content/'.$entry->id.'/edit')->assertForbidden();
        $this->post('/admin/content/media', ['slot' => 'auth', 'auth_key' => 'scripture'])->assertForbidden();
    }

    private function staff(string $role = 'administrator'): User
    {
        $user = User::factory()->create(['staff_role' => $role]);
        $this->actingAs($user)->withSession(['admin_verification' => ['user_id' => $user->id, 'version' => $user->staff_access_version, 'verified_at' => now()->timestamp]]);

        return $user;
    }

    private function entry(): stdClass
    {
        return DB::table('content_entries')->where('kind', 'page')->where('slug', AuthPresentation::SLUG)->first();
    }

    private function upload(): stdClass
    {
        $this->post('/admin/content/media', ['slot' => 'auth', 'auth_key' => 'scripture', 'image' => UploadedFile::fake()->image('capture.png')])
            ->assertRedirect()->assertSessionHas('editorial_upload.auth_key', 'scripture');

        return DB::table('editorial_assets')->first();
    }

    /** @param array<string, array{asset_id: ?string, alt: string}> $images @return array<string, mixed> */
    private function data(array $images): array
    {
        $entry = $this->entry();

        return ['kind' => 'page', 'version' => $entry->version, ...json_decode($entry->draft, true), 'auth_images' => $images];
    }

    /** @param array<string, array{asset_id: ?string, alt: string}> $images */
    private function save(array $images): void
    {
        $this->put('/admin/content/'.$this->entry()->id, $this->data($images))->assertRedirect()->assertSessionHasNoErrors();
    }

    private function publish(string $action = 'publish'): void
    {
        $entry = $this->entry();
        $this->post('/admin/content/'.$entry->id.'/publication', ['action' => $action, 'version' => $entry->version])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
}
