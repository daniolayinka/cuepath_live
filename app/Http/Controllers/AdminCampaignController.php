<?php

namespace App\Http\Controllers;

use App\AdminAudit;
use App\ArticleBody;
use App\CampaignAudience;
use App\CampaignService;
use App\Mail\CampaignMessage;
use App\PlanCatalog;
use App\PublicContent;
use App\StaffAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class AdminCampaignController extends Controller
{
    public function index(Request $request): Response
    {
        $records = DB::table('email_campaigns')->orderByDesc('id')->paginate(20, ['id', 'name', 'mode', 'status', 'version', 'scheduled_at', 'completed_at', 'created_at']);

        return $this->page($request, ['mode' => 'list', 'records' => $records]);
    }

    public function create(Request $request, CampaignAudience $audience, CampaignService $service): Response
    {
        $data = ['subject' => '', 'preheader' => '', 'body_format' => 'blocks', 'body_blocks' => [], 'audience_rules' => $audience->defaults()];
        $source = $request->query('source') ? DB::table('content_entries')->where('kind', 'post')->find((int) $request->query('source')) : null;
        if ($source) {
            $post = $service->decode($source->published ?: $source->draft);
            $data = [...$data, ...array_intersect_key($post, array_flip(['body', 'body_format', 'body_blocks'])), 'subject' => $post['title'], 'preheader' => $post['excerpt'], 'body_format' => $post['body_format'] ?? 'markdown'];
        }
        if ($request->query('duplicate')) {
            $original = DB::table('email_campaigns')->find((int) $request->query('duplicate'));
            abort_unless($original, 404);
            $data = $service->decode($original->snapshot ?: $original->draft);
            $source = $original->source_entry_id ? DB::table('content_entries')->find($original->source_entry_id) : null;
        }

        return $this->editor($request, null, ['name' => $source ? 'Email · '.$data['subject'] : '', 'mode' => $source ? 'from_blog' : 'email_only',
            'source_entry_id' => $source?->id, 'blog_title' => '', 'blog_slug' => '', 'blog_excerpt' => '', 'blog_author' => $request->user()->name, ...$data]);
    }

    public function edit(Request $request, int $campaign, CampaignService $service): Response
    {
        $record = DB::table('email_campaigns')->find($campaign);
        abort_unless($record, 404);

        return $this->editor($request, $record, ['name' => $record->name, 'mode' => $record->mode, 'source_entry_id' => $record->source_entry_id, ...$service->decode($record->draft)]);
    }

    public function store(Request $request, CampaignService $service): RedirectResponse
    {
        $data = $this->validateDraft($request);
        $id = DB::transaction(function () use ($request, $data): int {
            $sourceId = $data['mode'] === 'from_blog' ? ($data['source_entry_id'] ?? null) : null;
            if ($data['mode'] === 'blog_and_email') {
                $post = ['title' => $data['blog_title'], 'slug' => $data['blog_slug'], 'excerpt' => $data['blog_excerpt'], 'author' => $data['blog_author'],
                    'body_format' => 'blocks', 'body_blocks' => $data['body_blocks'], 'meta_title' => $data['blog_title'], 'meta_description' => $data['blog_excerpt'],
                    'canonical_url' => '', 'indexable' => true, 'follow_links' => true, 'social_title' => '', 'social_description' => ''];
                app(PublicContent::class)->validateDestination(['kind' => 'post', ...$post]);
                if (DB::table('content_entries')->where('kind', 'post')->where('slug', $post['slug'])->exists()) {
                    throw ValidationException::withMessages(['blog_slug' => 'This blog slug is already in use.']);
                }
                $sourceId = DB::table('content_entries')->insertGetId(['kind' => 'post', 'slug' => $post['slug'], 'draft' => json_encode($post, JSON_THROW_ON_ERROR),
                    'status' => 'draft', 'version' => 1, 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
                app(PublicContent::class)->revision($sourceId, $request->user()->id, 'create', 1, $post);
            }
            $draft = $this->draftFields($data);
            $id = DB::table('email_campaigns')->insertGetId(['name' => $data['name'], 'mode' => $data['mode'], 'source_entry_id' => $sourceId,
                'draft' => json_encode($draft, JSON_THROW_ON_ERROR), 'status' => 'draft', 'version' => 1, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            AdminAudit::record($request->user()->id, 'campaign.create', details: ['campaign_id' => $id, 'mode' => $data['mode']]);

            return $id;
        });

        return redirect()->route('admin.campaigns.edit', ['campaign' => $id])->with('status', 'Campaign draft created. Nothing has been sent.');
    }

    public function update(Request $request, int $campaign, CampaignService $service): RedirectResponse
    {
        $data = $this->validateDraft($request, $campaign);
        DB::transaction(function () use ($request, $campaign, $service, $data): void {
            $record = DB::table('email_campaigns')->where('id', $campaign)->lockForUpdate()->first();
            abort_unless($record, 404);
            $service->checkVersion($record, $data['version']);
            $service->editable($record);
            $draft = $this->draftFields($data);
            if (! StaffAccess::allows($request->user(), 'admin.send_campaigns')) {
                $draft['audience_rules'] = $service->decode($record->draft)['audience_rules'];
            }
            DB::table('campaign_recipients')->where('campaign_id', $campaign)->delete();
            DB::table('campaign_links')->where('campaign_id', $campaign)->delete();
            DB::table('email_campaigns')->where('id', $campaign)->update(['name' => $data['name'], 'draft' => json_encode($draft, JSON_THROW_ON_ERROR),
                'last_edited_by' => $request->user()->id, 'snapshot' => null, 'status' => 'draft', 'approved_by' => null, 'reviewed_at' => null, 'scheduled_at' => null, 'version' => $record->version + 1, 'updated_at' => now()]);
            AdminAudit::record($request->user()->id, 'campaign.save', details: ['campaign_id' => $campaign]);
        });

        return back()->with('status', 'Campaign saved. Any previous audience review and schedule have been cleared.');
    }

    public function action(Request $request, int $campaign, CampaignService $service): RedirectResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'action' => ['required', Rule::in(['review', 'send', 'schedule', 'cancel', 'resume'])],
            'scheduled_at' => ['required_if:action,schedule', 'nullable', 'date_format:Y-m-d\TH:i']]);
        if ($data['action'] === 'review') {
            $service->review($campaign, $request->user(), $data['version']);
        } else {
            DB::transaction(function () use ($request, $campaign, $service, $data): void {
                $record = DB::table('email_campaigns')->where('id', $campaign)->lockForUpdate()->first();
                abort_unless($record, 404);
                $service->checkVersion($record, $data['version']);
                if ($data['action'] === 'cancel') {
                    if (in_array($record->status, ['completed', 'cancelled'], true)) {
                        throw ValidationException::withMessages(['action' => 'This campaign is already finished.']);
                    }
                    DB::table('campaign_recipients')->where('campaign_id', $campaign)->whereIn('status', ['reviewed', 'queued'])->update(['status' => 'cancelled', 'updated_at' => now()]);
                    DB::table('email_campaigns')->where('id', $campaign)->update(['status' => 'cancelled', 'scheduled_at' => null, 'version' => $record->version + 1, 'updated_at' => now()]);
                } else {
                    $allowed = $data['action'] === 'resume' ? ['paused'] : ['reviewed'];
                    if (! in_array($record->status, $allowed, true) || ! $record->snapshot) {
                        throw ValidationException::withMessages(['action' => 'Save and review the audience before sending or scheduling.']);
                    }
                    $service->validateSource($record);
                    $scheduled = null;
                    if ($data['action'] === 'schedule') {
                        $scheduled = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], PublicContent::TIMEZONE)->startOfMinute()->utc();
                        if (! $scheduled->isFuture()) {
                            throw ValidationException::withMessages(['scheduled_at' => 'Choose a future time in Africa/Lagos.']);
                        }
                    }
                    DB::table('email_campaigns')->where('id', $campaign)->update(['status' => $scheduled ? 'scheduled' : 'reviewed', 'scheduled_at' => $scheduled,
                        'version' => $record->version + 1, 'updated_at' => now()]);
                    if (! $scheduled) {
                        $service->start($campaign);
                    }
                }
                AdminAudit::record($request->user()->id, 'campaign.'.$data['action'], details: ['campaign_id' => $campaign]);
            });
        }

        return back()->with('status', match ($data['action']) {
            'review' => 'Audience reviewed and frozen. Inspect the recipient list before sending.', 'schedule' => 'Campaign scheduled in Africa/Lagos.', 'cancel' => 'Campaign cancelled. Emails already transmitted cannot be recalled.', default => 'Campaign queued. Sending uses the database/campaigns worker and rechecks every recipient.'
        });
    }

    public function preview(Request $request, int $campaign, CampaignService $service): \Illuminate\Http\Response
    {
        $record = DB::table('email_campaigns')->find($campaign);
        abort_unless($record, 404);
        $data = $service->decode($record->snapshot ?: $record->draft);
        $data['blog_url'] ??= $record->source_entry_id ? $this->sourceUrl($record->source_entry_id) : null;

        return response()->view('emails.campaign', $service->messageData($data))->header('Cache-Control', 'no-store');
    }

    public function testEmail(Request $request, int $campaign, CampaignService $service): RedirectResponse
    {
        $record = DB::table('email_campaigns')->find($campaign);
        abort_unless($record, 404);
        $data = $service->decode($record->snapshot ?: $record->draft);
        $data['blog_url'] ??= $record->source_entry_id ? $this->sourceUrl($record->source_entry_id) : null;
        $service->validateContent($data);
        Mail::mailer(config('campaigns.mailer') ?: config('mail.default'))->to($request->user()->email)->send(new CampaignMessage($service->messageData($data, test: true)));
        AdminAudit::record($request->user()->id, 'campaign.test', details: ['campaign_id' => $campaign]);

        return back()->with('status', 'Test email accepted by the mail transport for your own staff address. It is excluded from campaign reports.');
    }

    public function segments(Request $request): Response
    {
        return $this->page($request, ['mode' => 'segments', 'segments' => DB::table('campaign_segments')->orderBy('name')->get()->map(fn (stdClass $segment): array => [...(array) $segment, 'rules' => app(CampaignService::class)->decode($segment->rules)])]);
    }

    public function saveSegment(Request $request, ?int $segment = null): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('campaign_segments', 'name')->ignore($segment)], 'version' => ['required', 'integer', 'min:0'], ...app(CampaignAudience::class)->validationRules('rules')]);
        DB::transaction(function () use ($request, $data, $segment): void {
            $record = $segment ? DB::table('campaign_segments')->where('id', $segment)->lockForUpdate()->first() : null;
            abort_if($segment && ! $record, 404);
            if ($record && $record->version !== $data['version']) {
                throw ValidationException::withMessages(['version' => 'This segment changed. Reload before saving.']);
            }
            $values = ['name' => $data['name'], 'rules' => json_encode($data['rules'], JSON_THROW_ON_ERROR), 'version' => ($record->version ?? 0) + 1, 'updated_at' => now()];
            if ($record) {
                DB::table('campaign_segments')->where('id', $segment)->update($values);
            } else {
                $segment = DB::table('campaign_segments')->insertGetId([...$values, 'created_by' => $request->user()->id, 'created_at' => now()]);
            }
            AdminAudit::record($request->user()->id, 'campaign.segment.save', details: ['segment_id' => $segment]);
        });

        return back()->with('status', 'Segment saved. Reviewed campaigns keep their previously approved rules and recipients.');
    }

    /** @return array<string, mixed> */
    private function validateDraft(Request $request, ?int $id = null): array
    {
        $canSend = StaffAccess::allows($request->user(), 'admin.send_campaigns');
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'preheader' => ['nullable', 'string', 'max:250'], 'mode' => ['required', Rule::in(['email_only', 'from_blog', 'blog_and_email'])],
            'version' => [$id ? 'required' : 'nullable', 'integer', 'min:1'],
            'source_entry_id' => ['nullable', 'required_if:mode,from_blog', 'integer', Rule::exists('content_entries', 'id')->where('kind', 'post')],
            'blog_title' => ['required_if:mode,blog_and_email', 'nullable', 'string', 'max:200'], 'blog_slug' => ['required_if:mode,blog_and_email', 'nullable', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'blog_excerpt' => ['required_if:mode,blog_and_email', 'nullable', 'string', 'max:1000'], 'blog_author' => ['required_if:mode,blog_and_email', 'nullable', 'string', 'max:120'],
            'body_format' => ['required', Rule::in(['blocks'])], 'body_blocks' => ['required', 'array', 'min:1', 'max:100'],
            'body_blocks.*' => ['array:id,type,html,embed_code,title,height,asset_id,alt,caption'], 'body_blocks.*.id' => ['required', 'uuid', 'distinct'],
            'body_blocks.*.type' => ['required', Rule::in(['paragraph', 'heading', 'subheading', 'quote', 'bullets', 'numbered', 'image', 'embed'])],
            'body_blocks.*.html' => ['nullable', 'string', 'max:20000'], 'body_blocks.*.embed_code' => ['nullable', 'string', 'max:10000'],
            'body_blocks.*.title' => ['nullable', 'string', 'max:300'], 'body_blocks.*.height' => ['nullable', 'integer', 'between:200,2000'],
            'body_blocks.*.asset_id' => ['nullable', 'uuid', 'exists:editorial_assets,id'], 'body_blocks.*.alt' => ['nullable', 'string', 'max:300'], 'body_blocks.*.caption' => ['nullable', 'string', 'max:500'],
            ...($canSend ? app(CampaignAudience::class)->validationRules() : [])]);
        $data['audience_rules'] ??= app(CampaignAudience::class)->defaults();

        return app(ArticleBody::class)->normalize($data);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function draftFields(array $data): array
    {
        return array_intersect_key($data, array_flip(['subject', 'preheader', 'body_format', 'body_blocks', 'audience_rules', 'blog_title', 'blog_slug', 'blog_excerpt', 'blog_author']));
    }

    private function sourceUrl(int $id): ?string
    {
        $post = app(PublicContent::class)->published('post')->where('id', $id)->first();

        return $post ? rtrim(config('customer.public_url'), '/').'/blog/'.$post->published_slug : null;
    }

    /** @param array<string, mixed> $draft */
    private function editor(Request $request, ?stdClass $record, array $draft): Response
    {
        $canSend = StaffAccess::allows($request->user(), 'admin.send_campaigns');
        $recipients = $record && $canSend ? DB::table('campaign_recipients')->where('campaign_id', $record->id)->orderBy('id')->paginate(25,
            ['id', 'user_id', 'email', 'status', 'reason', 'accepted_at', 'delivered_at', 'first_opened_at', 'last_opened_at', 'open_count', 'first_clicked_at', 'last_clicked_at', 'click_count', 'unsubscribed_at', 'converted_at', 'conversion_payment_id'])->withQueryString() : null;
        $recipients?->through(fn ($row): array => [...(array) $row, 'email' => StaffAccess::maskedEmail($row->email)]);
        $stats = $record ? DB::table('campaign_recipients')->where('campaign_id', $record->id)->selectRaw('COUNT(*) AS recipients, SUM(accepted_at IS NOT NULL) AS accepted, SUM(delivered_at IS NOT NULL) AS delivered, SUM(first_opened_at IS NOT NULL) AS unique_opens, COALESCE(SUM(open_count),0) AS total_opens, SUM(first_clicked_at IS NOT NULL) AS unique_clicks, COALESCE(SUM(click_count),0) AS total_clicks, SUM(unsubscribed_at IS NOT NULL) AS unsubscribed, SUM(converted_at IS NOT NULL) AS conversions')->first() : null;
        $counts = $record ? DB::table('campaign_recipients')->where('campaign_id', $record->id)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status') : [];

        return $this->page($request, ['mode' => 'edit', 'campaign' => $record ? collect((array) $record)->except(['draft', 'snapshot'])->all() : null, 'draft' => $draft,
            'canReview' => $record && $canSend && app(CampaignService::class)->reviewerIsIndependentWhenRequired($record, $draft, $request->user()),
            'recipients' => $recipients, 'stats' => $stats, 'statusCounts' => $counts,
            'linkStats' => $record ? DB::table('campaign_links')->leftJoin('campaign_events', fn ($join) => $join->on('campaign_events.link_id', '=', 'campaign_links.id')->where('campaign_events.event', 'click'))
                ->where('campaign_links.campaign_id', $record->id)->groupBy('campaign_links.id', 'campaign_links.url')->selectRaw('campaign_links.url, COUNT(campaign_events.id) AS clicks')->get() : [],
            'draftBodyHtml' => app(ArticleBody::class)->render($draft, true),
            'bodyImagePreviews' => collect($draft['body_blocks'] ?? [])->where('type', 'image')->mapWithKeys(fn (array $block): array => [$block['asset_id'] => app(PublicContent::class)->assetUrl($block['asset_id'], true)])->all(),
            'uploadUrl' => route('admin.content.media.store'), 'uploadedAsset' => $request->session()->get('editorial_upload'), 'embedHosts' => config('content.embed_hosts'),
            'posts' => DB::table('content_entries')->where('kind', 'post')->orderByDesc('id')->get(['id', 'slug', 'draft', 'status'])->map(fn (stdClass $post): array => ['id' => $post->id, 'title' => app(CampaignService::class)->decode($post->draft)['title'], 'status' => $post->status]),
            'sourceEditUrl' => $record?->source_entry_id ? route('admin.content.edit', ['entry' => $record->source_entry_id]) : null,
            'saveUrl' => $record ? route('admin.campaigns.update', ['campaign' => $record->id]) : route('admin.campaigns.store'),
            'actionUrl' => $record ? route('admin.campaigns.action', ['campaign' => $record->id]) : null,
            'previewUrl' => $record ? route('admin.campaigns.preview', ['campaign' => $record->id]) : null,
            'testUrl' => $record ? route('admin.campaigns.test', ['campaign' => $record->id]) : null,
            'segments' => $canSend ? DB::table('campaign_segments')->orderBy('name')->get()->map(fn (stdClass $segment): array => [...(array) $segment, 'rules' => app(CampaignService::class)->decode($segment->rules)]) : [],
        ]);
    }

    /** @param array<string, mixed> $props */
    private function page(Request $request, array $props): Response
    {
        return Inertia::render('AdminCampaigns', [...app(PublicContent::class)->adminProps($request->user()),
            'canSend' => StaffAccess::allows($request->user(), 'admin.send_campaigns'), 'status' => $request->session()->get('status'),
            'audienceDefaults' => app(CampaignAudience::class)->defaults(), 'subscriptionOptions' => CampaignAudience::SUBSCRIPTIONS,
            'planOptions' => app(PlanCatalog::class)->all(), 'campaignOptions' => DB::table('email_campaigns')->orderByDesc('id')->limit(100)->get(['id', 'name']),
            'campaignUrl' => route('admin.campaigns'), 'segmentUrl' => route('admin.campaigns.segments'),
            'cooldownHours' => config('campaigns.contact_cooldown_hours'), 'workerConnection' => config('campaigns.queue_connection'), ...$props]);
    }
}
