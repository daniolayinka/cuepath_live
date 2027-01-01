<?php

namespace App\Http\Controllers;

use App\ArticleBody;
use App\AuthPresentation;
use App\Http\Requests\SaveContentRequest;
use App\LandingContent;
use App\PlanCatalog;
use App\PublicContent;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class AdminContentController extends Controller
{
    public function index(Request $request, string $kind, PublicContent $content): Response
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($data['search'] ?? '');
        $records = DB::table('content_entries')->where('kind', $kind)
            ->when($search !== '', fn ($query) => $query->where('draft->title', 'like', '%'.$search.'%'))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $records->through(fn (stdClass $entry): array => [
            'id' => $entry->id, 'title' => $content->decode($entry->draft)['title'], 'slug' => $entry->slug,
            'status' => $entry->status, 'unpublished_changes' => $entry->draft !== $entry->published,
            'scheduled_at' => $entry->scheduled_at, 'published_at' => $entry->published_at,
            'edit_url' => route('admin.content.edit', ['entry' => $entry->id]),
        ]);

        return Inertia::render('AdminContent', [...$content->adminProps($request->user()), 'kind' => $kind,
            'mode' => 'list', 'records' => $records, 'search' => $search, 'status' => $request->session()->get('status'),
            'listUrl' => $this->listUrl($kind), 'createUrl' => $kind === 'page' ? null : route('admin.content.create', ['kind' => $kind])]);
    }

    public function create(Request $request, string $kind, PublicContent $content): Response
    {
        abort_unless(in_array($kind, ['post', 'faq'], true), 404);

        return $this->editor($request, $content, null, $kind);
    }

    public function edit(Request $request, int $entry, PublicContent $content): Response
    {
        $record = DB::table('content_entries')->find($entry);
        abort_unless($record, 404);

        return $this->editor($request, $content, $record, $record->kind);
    }

    public function store(SaveContentRequest $request, PublicContent $content): RedirectResponse
    {
        $data = app(ArticleBody::class)->normalize($request->validated());
        abort_unless(in_array($data['kind'], ['post', 'faq'], true), 403);
        $content->validateDestination($data);
        $id = DB::transaction(function () use ($data, $request, $content): int {
            $snapshot = array_diff_key($data, array_flip(['kind', 'version']));
            $id = DB::table('content_entries')->insertGetId(['kind' => $data['kind'], 'slug' => $data['slug'],
                'draft' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'status' => 'draft', 'version' => 1,
                'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $content->revision($id, $request->user()->id, 'create', 1, $snapshot);

            return $id;
        });

        return redirect()->route('admin.content.edit', ['entry' => $id])->with('status', 'Draft created. It is not public until published.');
    }

    public function update(SaveContentRequest $request, int $entry, PublicContent $content): RedirectResponse
    {
        DB::transaction(function () use ($request, $entry, $content): void {
            $record = DB::table('content_entries')->where('id', $entry)->lockForUpdate()->first();
            abort_unless($record, 404);
            $data = app(ArticleBody::class)->normalize($request->validated());
            abort_unless($data['kind'] === $record->kind && ($record->kind !== 'page' || $data['slug'] === $record->slug), 422);
            $content->checkVersion($record, $data['version']);
            $content->validateDestination($data, $record);
            $snapshot = array_diff_key($data, array_flip(['kind', 'version']));
            DB::table('content_entries')->where('id', $entry)->update(['slug' => $data['slug'],
                'draft' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'version' => $record->version + 1,
                'status' => $record->published ? 'published' : 'draft', 'scheduled_at' => null,
                'updated_by' => $request->user()->id, 'updated_at' => now()]);
            $content->revision($entry, $request->user()->id, 'save', $record->version + 1, $snapshot);
        });

        return redirect()->route('admin.content.edit', ['entry' => $entry])->with('status', 'Draft saved. The public version is unchanged. Any previous schedule has been cancelled.');
    }

    public function publication(Request $request, int $entry, PublicContent $content): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['publish', 'schedule', 'unpublish'])],
            'version' => ['required', 'integer', 'min:1'], 'publish_at' => ['required_if:action,schedule', 'nullable', 'date_format:Y-m-d\TH:i']]);
        DB::transaction(function () use ($data, $request, $entry, $content): void {
            $record = DB::table('content_entries')->where('id', $entry)->lockForUpdate()->first();
            abort_unless($record, 404);
            $content->checkVersion($record, $data['version']);
            if ($data['action'] === 'publish') {
                $content->publish($record, $request->user()->id);

                return;
            }
            $scheduled = null;
            if ($data['action'] === 'schedule') {
                $scheduled = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['publish_at'], PublicContent::TIMEZONE)->startOfMinute()->utc();
                if (! $scheduled->isFuture()) {
                    throw ValidationException::withMessages(['publish_at' => 'Choose a future time in '.PublicContent::TIMEZONE.'.']);
                }
                $content->validateDestination(['kind' => $record->kind, ...$content->decode($record->draft)], $record);
            }
            DB::table('content_entries')->where('id', $entry)->update([
                'status' => $scheduled ? 'scheduled' : 'archived', 'scheduled_at' => $scheduled,
                'published' => $scheduled ? $record->published : null, 'published_slug' => $record->published_slug,
                'version' => $record->version + 1, 'updated_at' => now(),
            ]);
            $content->revision($entry, $request->user()->id, $data['action'], $record->version + 1, $content->decode($record->draft));
        });

        return redirect()->route('admin.content.edit', ['entry' => $entry])->with('status', match ($data['action']) {
            'publish' => 'Published. The public page now uses this version.',
            'schedule' => 'Publication scheduled in '.PublicContent::TIMEZONE.'.',
            default => 'Unpublished and archived. It is no longer available publicly.',
        });
    }

    public function restore(Request $request, int $entry, int $revision, PublicContent $content): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($data, $request, $entry, $revision, $content): void {
            $record = DB::table('content_entries')->where('id', $entry)->lockForUpdate()->first();
            abort_unless($record, 404);
            $content->checkVersion($record, $data['version']);
            $historical = DB::table('content_revisions')->where('id', $revision)->where('entry_id', $entry)->first();
            abort_unless($historical, 404);
            $snapshot = $content->decode($historical->snapshot);
            $content->validateDestination(['kind' => $record->kind, ...$snapshot], $record);
            if (DB::table('content_entries')->where('kind', $record->kind)->where('slug', $snapshot['slug'])->where('id', '!=', $entry)->exists()) {
                throw ValidationException::withMessages(['version' => 'The historical slug is now in use. Edit the current draft instead.']);
            }
            DB::table('content_entries')->where('id', $entry)->update(['draft' => $historical->snapshot, 'slug' => $snapshot['slug'],
                'status' => $record->published ? 'published' : 'draft', 'scheduled_at' => null, 'version' => $record->version + 1,
                'updated_by' => $request->user()->id, 'updated_at' => now()]);
            $content->revision($entry, $request->user()->id, 'restore', $record->version + 1, $snapshot);
        });

        return redirect()->route('admin.content.edit', ['entry' => $entry])->with('status', 'Revision restored to the draft. Review and publish it separately.');
    }

    public function preview(Request $request, int $entry, PublicContent $content): Response
    {
        $record = DB::table('content_entries')->find($entry);
        abort_unless($record, 404);
        $data = $content->present($content->decode($record->draft), true);
        $data['title'] ??= 'Preview';
        if ($record->kind === 'page' && $record->slug === AuthPresentation::SLUG) {
            return Inertia::render('Auth', ['mode' => 'login', 'googleEnabled' => false,
                'presentationPreview' => true, 'authPresentation' => app(AuthPresentation::class)->present($data, true),
                'backUrl' => route('admin.content.edit', ['entry' => $entry])]);
        }
        $seo = $content->seo(['meta_title' => '', ...$data], '/', true);
        if (PublicContent::isLegalPage($record->kind, $record->slug)) {
            return $content->render('LegalPage', ['content' => $data, 'preview' => true, 'backUrl' => route('admin.content.edit', ['entry' => $entry])], $seo);
        }
        if ($record->kind === 'post') {
            return $content->render('Blog', ['article' => $data, 'preview' => true, 'backUrl' => route('admin.content.edit', ['entry' => $entry]),
                'appUrl' => config('customer.app_url'), 'faqs' => []], $seo);
        }
        if ($record->kind === 'page' && in_array($record->slug, ['home', 'features'], true)) {
            return $content->render('PublicSite', ['page' => $record->slug, 'content' => $data, 'faqs' => $content->faqs($record->slug),
                'preview' => true, 'appUrl' => config('customer.app_url'), 'prices' => app(PlanCatalog::class)->prices(),
                'defaultPaidPlan' => app(PlanCatalog::class)->find()], $seo);
        }

        return Inertia::render('ContentPreview', ['kind' => $record->kind, 'content' => $data,
            'backUrl' => route('admin.content.edit', ['entry' => $entry]), 'seo' => $seo]);
    }

    private function listUrl(string $kind): string
    {
        return route('admin.content.'.match ($kind) {
            'page' => 'pages', 'faq' => 'faqs', default => 'posts'
        });
    }

    private function editor(Request $request, PublicContent $content, ?stdClass $record, string $kind): Response
    {
        $draft = $record ? $content->decode($record->draft) : ['title' => '', 'slug' => $kind === 'faq' ? 'faq-'.Str::lower(Str::random(12)) : '',
            'answer' => '', 'placements' => ['home'], 'sort_order' => 100, 'excerpt' => '', 'body' => '', 'author' => $request->user()->name,
            'meta_title' => '', 'meta_description' => '', 'canonical_url' => '', 'indexable' => true, 'follow_links' => true,
            'social_title' => '', 'social_description' => '', 'social_image_id' => null, 'social_image_alt' => '', 'cover_image_id' => null, 'cover_image_alt' => ''];
        $draft = app(LandingContent::class)->defaults($draft);
        $draft = app(AuthPresentation::class)->defaults($draft);
        if ($record && in_array($kind, ['page', 'post'], true) && $record->slug !== AuthPresentation::SLUG) {
            $path = $kind === 'post' ? '/blog/'.$record->slug : PublicContent::pagePath($record->slug);
            $seo = $content->seo($draft, $path);
            $draft += ['canonical_url' => '', 'social_image_id' => null, 'social_image_alt' => ''];
            foreach (['meta_title' => 'title', 'meta_description' => 'description', 'social_title' => 'social_title', 'social_description' => 'social_description'] as $field => $key) {
                $draft[$field] = $seo[$key];
            }
        }
        $landingPreviews = [];
        foreach ($draft['landing_images'] ?? [] as $key => $image) {
            if (! empty($image['asset_id'])) {
                $landingPreviews[$key] = $content->assetUrl($image['asset_id'], true);
            }
        }
        $revisions = $record ? DB::table('content_revisions')->where('entry_id', $record->id)->orderByDesc('id')->paginate(10, ['id', 'action', 'version', 'actor_id', 'created_at'])->withQueryString()
            ->through(fn (stdClass $revision): array => [...(array) $revision, 'restore_url' => route('admin.content.restore', ['entry' => $record->id, 'revision' => $revision->id])]) : null;

        return Inertia::render('AdminContent', [...$content->adminProps($request->user()), 'kind' => $kind, 'mode' => 'edit',
            'entry' => $record ? ['id' => $record->id, 'version' => $record->version, 'status' => $record->status,
                'scheduled_at' => $record->scheduled_at, 'unpublished_changes' => $record->draft !== $record->published] : null,
            'landingImagePreviews' => $landingPreviews,
            'authImageSlots' => AuthPresentation::SLOTS,
            'authImagePreviews' => $record?->slug === AuthPresentation::SLUG ? app(AuthPresentation::class)->present($draft, true)['images'] : (object) [],
            'defaultCanonical' => isset($path) ? rtrim(config('customer.public_url'), '/').$path : null,
            'draft' => $draft, 'revisions' => $revisions, 'status' => $request->session()->get('status'),
            'listUrl' => $this->listUrl($kind), 'saveUrl' => $record ? route('admin.content.update', ['entry' => $record->id]) : route('admin.content.store'),
            'publicationUrl' => $record ? route('admin.content.publication', ['entry' => $record->id]) : null,
            'previewUrl' => $record ? route('admin.content.preview', ['entry' => $record->id]) : null,
            'restoreBaseUrl' => $record ? route('admin.content.edit', ['entry' => $record->id]) : null,
            'campaignCreateUrl' => $record && $kind === 'post' ? route('admin.campaigns.create', ['source' => $record->id]) : null,
            'uploadUrl' => route('admin.content.media.store'), 'uploadedAsset' => $request->session()->get('editorial_upload'),
            'coverPreviewUrl' => empty($draft['cover_image_id']) ? null : $content->assetUrl($draft['cover_image_id'], true),
            'socialPreviewUrl' => empty($draft['social_image_id']) ? null : $content->assetUrl($draft['social_image_id'], true),
            'isLegalPage' => PublicContent::isLegalPage($kind, $record?->slug),
            'draftBodyHtml' => ($kind === 'post' || PublicContent::isLegalPage($kind, $record?->slug)) ? app(ArticleBody::class)->render($draft, true) : '',
            'bodyImagePreviews' => collect($draft['body_blocks'] ?? [])->where('type', 'image')->mapWithKeys(fn (array $block): array => [$block['asset_id'] => $content->assetUrl($block['asset_id'], true)])->all(),
            'embedHosts' => config('content.embed_hosts'),
        ]);
    }
}
