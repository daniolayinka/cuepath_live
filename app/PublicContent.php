<?php

namespace App;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class PublicContent
{
    public const TIMEZONE = 'Africa/Lagos';

    public static function isLegalPage(?string $kind, ?string $slug): bool
    {
        return $kind === 'page' && in_array($slug, ['privacy-policy', 'terms-of-service'], true);
    }

    /** @return array<string, string> CMS page slugs mapped to public paths. */
    public static function destinationPaths(): array
    {
        $pages = json_decode(file_get_contents(resource_path('content/public-destinations.json')), true, flags: JSON_THROW_ON_ERROR);
        $paths = [];
        foreach ($pages as $path => $page) {
            if (! isset($page['anchor'])) {
                $paths[str_replace('/', '-', $path)] = '/'.$path;
            }
        }

        return $paths;
    }

    public static function pagePath(string $slug): string
    {
        return self::destinationPaths()[$slug] ?? ($slug === 'home' ? '/' : '/'.$slug);
    }

    public function published(string $kind): Builder
    {
        return DB::table('content_entries')->where('kind', $kind)->whereNotNull('published')
            ->whereIn('status', ['published', 'scheduled'])->where('published_at', '<=', now());
    }

    /** @return array<string, mixed> */
    public function decode(?string $value): array
    {
        return $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    /** @return array<string, mixed> */
    public function page(string $slug): array
    {
        $entry = $this->published('page')->where('published_slug', $slug)->first();
        abort_unless($entry, 404);

        return $this->decode($entry->published);
    }

    /** @return array<int, array<string, mixed>> */
    public function faqs(?string $placement = null): array
    {
        return $this->published('faq')->get()->map(fn (stdClass $entry): array => ['id' => $entry->id, ...$this->decode($entry->published)])
            ->filter(fn (array $faq): bool => $placement === null || in_array($placement, $faq['placements'], true))
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values()->all();
    }

    /** @param array<string, mixed> $data */
    public function validateDestination(array $data, ?stdClass $entry = null): void
    {
        app(AuthPresentation::class)->validateImages($data);
        if (! empty($data['canonical_url'])) {
            $url = parse_url($data['canonical_url']);
            $base = parse_url(config('customer.public_url'));
            if (! is_array($url) || ($url['scheme'] ?? '') !== $base['scheme'] || ($url['host'] ?? '') !== $base['host']
                || ($url['port'] ?? null) !== ($base['port'] ?? null) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
                || (! in_array($url['path'] ?? '/', self::destinationPaths(), true) && ! preg_match('~^/(?:features|pricing|terms-of-service|privacy-policy|blog(?:/[a-z0-9]+(?:-[a-z0-9]+)*)?)?/?$~', $url['path'] ?? '/'))) {
                throw ValidationException::withMessages(['canonical_url' => 'Use a public CuePath page URL on '.config('customer.public_url').'.']);
            }
        }
        if (($data['kind'] ?? $entry?->kind) === 'post') {
            $collision = DB::table('content_entries')->where('kind', 'post')->where('published_slug', $data['slug'])->when($entry, fn (Builder $query) => $query->where('id', '!=', $entry->id))->exists();
            $redirect = DB::table('content_redirects')->where('slug', $data['slug'])->when($entry, fn (Builder $query) => $query->where('entry_id', '!=', $entry->id))->exists();
            if ($collision || $redirect) {
                throw ValidationException::withMessages(['slug' => 'This slug is reserved by a published post or an existing redirect.']);
            }
        }
        app(LandingContent::class)->validateImages($data);
        foreach (['cover_image_id', 'social_image_id'] as $field) {
            if (! empty($data[$field])) {
                $asset = DB::table('editorial_assets')->find($data[$field]);
                if (! $asset || ! Storage::disk('local')->exists($asset->path)) {
                    throw ValidationException::withMessages([$field => 'Upload an available editorial image before publishing.']);
                }
            }
        }
        foreach ($data['body_blocks'] ?? [] as $index => $block) {
            if (($block['type'] ?? '') === 'embed') {
                app(ArticleBody::class)->embed($block['embed_code'], 'body_blocks.'.$index.'.embed_code');
            }
            if (($block['type'] ?? '') === 'image') {
                $asset = DB::table('editorial_assets')->find($block['asset_id']);
                if (! $asset || ! Storage::disk('local')->exists($asset->path)) {
                    throw ValidationException::withMessages(['body_blocks.'.$index.'.asset_id' => 'Upload an available editorial image before publishing.']);
                }
            }
        }
    }

    public function checkVersion(stdClass $entry, int $version): void
    {
        if ((int) $entry->version !== $version) {
            throw ValidationException::withMessages(['version' => 'This content changed in another session. Reload it before saving or publishing.']);
        }
    }

    /** @param array<string, mixed> $data */
    public function revision(int $entryId, ?int $actorId, string $action, int $version, array $data): void
    {
        DB::table('content_revisions')->insert(['entry_id' => $entryId, 'actor_id' => $actorId, 'action' => $action,
            'version' => $version, 'snapshot' => json_encode($data, JSON_THROW_ON_ERROR), 'created_at' => now()]);
        AdminAudit::record($actorId, 'content.'.$action, details: ['entry_id' => $entryId, 'version' => $version]);
    }

    public function publish(stdClass $entry, ?int $actorId): void
    {
        $data = $this->decode($entry->draft);
        $this->validateDestination(['kind' => $entry->kind, ...$data], $entry);
        if ($entry->kind === 'post' && $entry->published_slug && $entry->published_slug !== $entry->slug) {
            DB::table('content_redirects')->updateOrInsert(['slug' => $entry->published_slug], ['entry_id' => $entry->id, 'created_at' => now()]);
        }
        if ($entry->kind === 'post') {
            DB::table('content_redirects')->where('slug', $entry->slug)->where('entry_id', $entry->id)->delete();
        }
        DB::table('content_entries')->where('id', $entry->id)->update([
            'published' => $entry->draft, 'published_slug' => $entry->slug, 'status' => 'published',
            'published_at' => $entry->published_at ?? now(), 'scheduled_at' => null, 'version' => $entry->version + 1, 'updated_at' => now(),
        ]);
        $this->revision($entry->id, $actorId, 'publish', $entry->version + 1, $data);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function present(array $data, bool $preview = false): array
    {
        $data = app(LandingContent::class)->present($data, $preview);

        return [...$data,
            'body_html' => isset($data['body']) || ($data['body_format'] ?? '') === 'blocks' ? app(ArticleBody::class)->render($data, $preview) : null,
            'cover_url' => empty($data['cover_image_id']) ? null : $this->assetUrl($data['cover_image_id'], $preview),
        ];
    }

    public function assetUrl(string $id, bool $preview = false): string
    {
        return $preview ? route('admin.content.media.show', ['asset' => $id]) : rtrim(config('customer.public_url'), '/').route('public.media', ['asset' => $id], false);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function seo(array $data, string $path, bool $preview = false): array
    {
        $canonical = $data['canonical_url'] ?? '';
        $title = ($data['meta_title'] ?? '') ?: $data['title'];
        $description = ($data['meta_description'] ?? '') ?: (($data['excerpt'] ?? '') ?: (($data['hero_description'] ?? '') ?: $title));

        $originalDescription = 'Preview cues in CuePath, then present on a projector or add your private live output URL as a browser source in OBS or another compatible production tool.';
        if ($description === $originalDescription) {
            $description = match ($path) {
                '/features' => 'Explore CuePath Studio tools for Scripture, lyrics, camera inputs, audio, captions and shared presentations.',
                '/pricing' => 'Compare CuePath plans for Bible presentation, Studio collaboration and Studio Live camera, recording and streaming features.',
                '/blog' => 'Read CuePath guides and updates on preparing slides, managing sound and presenting your next live event.',
                default => $description,
            };
        }

        return [
            'title' => $title, 'description' => $description,
            'canonical' => $canonical ?: rtrim(config('customer.public_url'), '/').$path,
            'robots' => ($preview || ! ($data['indexable'] ?? true) ? 'noindex' : 'index').', '.($preview || ! ($data['follow_links'] ?? true) ? 'nofollow' : 'follow'),
            'social_title' => ($data['social_title'] ?? '') ?: $title,
            'social_description' => ($data['social_description'] ?? '') ?: $description,
            'social_image' => empty($data['social_image_id']) ? (empty($data['cover_image_id']) ? rtrim(config('customer.public_url'), '/').'/marketing/landing/studio-demo-camera.webp' : $this->assetUrl($data['cover_image_id'], $preview)) : $this->assetUrl($data['social_image_id'], $preview),
            'social_image_alt' => ($data['social_image_alt'] ?? '') ?: (($data['cover_image_alt'] ?? '') ?: 'CuePath Studio camera preview and live output'),
            'type' => isset($data['body']) || ($data['body_format'] ?? '') === 'blocks' ? 'article' : 'website',
        ];
    }

    /** @param array<string, mixed> $props @param array<string, mixed> $seo */
    public function render(string $component, array $props, array $seo): Response
    {
        if (in_array($component, ['PublicSite', 'Billing'], true)) {
            $props['studioTrialOffer'] = config('billing.trial_signups') ? [
                'label' => 'Try Studio free for two months',
                'note' => 'For new workspaces. No card required.',
            ] : null;
        }

        return Inertia::render($component, [...$props, 'seo' => $seo])->withViewData([
            'seo' => $seo, 'publicFallback' => $props['article'] ?? $props['content'] ?? null,
            'publicFaqs' => $props['faqs'] ?? [], 'publicListing' => $props['articles'] ?? [],
        ]);
    }

    /** @return array<string, mixed> */
    public function adminProps(User $user): array
    {
        $navigation = collect(['index' => 'Overview', 'accounts' => 'Accounts', 'staff' => 'Staff', 'plans' => 'Plans', 'payments' => 'Payments', 'campaigns' => 'Campaigns', 'marketing' => 'Customer journey', 'operations' => 'Operations', 'audit' => 'Audit history', 'content.pages' => 'Pages & SEO', 'content.faqs' => 'FAQs', 'content.posts' => 'Blog'])
            ->filter(fn (string $label, string $key): bool => $key === 'index' || StaffAccess::allows($user, str_starts_with($key, 'content.') ? 'admin.content' : 'admin.'.$key))
            ->map(fn (string $label, string $key): array => ['label' => $label, 'url' => route('admin.'.$key), 'section' => $key === 'index' ? 'overview' : $key])->values()->all();

        return ['navigation' => $navigation, 'staffRole' => StaffAccess::isSuper($user) ? 'Super Admin' : str_replace('_', ' ', $user->staff_role), 'canPublish' => StaffAccess::allows($user, 'admin.publish'),
            'editorialTimezone' => self::TIMEZONE, 'urls' => ['accounts' => route('admin.accounts'), 'logout' => route('logout'), 'studio' => route('studio'), 'plans' => route('admin.plans'), 'marketing' => route('admin.marketing')]];
    }
}
