<?php

namespace App\Http\Controllers;

use App\BibleApi;
use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\LogoAsset;
use App\Models\MediaAsset;
use App\Models\MediaGroup;
use App\Models\StudioState;
use App\Models\TickerGroup;
use App\Models\User;
use App\ProgrammeEgress;
use App\ProgrammeLink;
use App\RemoteProductionStatus;
use App\SongLyrics;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanionController extends Controller
{
    public function show(Request $request): Response
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'companion');

        return Inertia::render('Companion', ['tvUrl' => route('companion.tv'), 'castReceiverId' => config('services.cast.receiver_id')]);
    }

    private function target(Request $request, bool $lockPairing = false): User
    {
        $user = $request->user();
        app(WorkspaceAccess::class)->requireFeature($user, 'companion');
        $id = $request->session()->get('companion_pairing');
        if (! $id) {
            return $user;
        }
        $pairing = DB::table('companion_pairings')->where('id', $id)->where('claimed_by', $user->id)->whereNull('revoked_at')->where('connected_until', '>', now())
            ->when($lockPairing, fn ($query) => $query->lockForUpdate())->first();
        $target = $pairing ? User::find($pairing->target_user_id) : null;
        abort_unless($target && $target->is_active && $target->workspaceId() === $user->workspaceId(), 409, 'The paired session ended. Disconnect and pair again, or use your own output.');
        app(WorkspaceAccess::class)->requireFeature($target, 'companion');

        return $target;
    }

    private function activeCursor(StudioState $state): ?array
    {
        $cursor = $state->companion_cursor;
        if (($cursor['revision'] ?? null) === $state->revision) {
            $background = $state->background;
            if (($background['kind'] ?? null) === 'slideshow' && $background['playing'] && $cursor['type'] === 'media') {
                $elapsed = max(0, now()->getTimestampMs() - $background['anchor_at']) / 1000;
                $index = (int) floor(($background['position'] + $elapsed) / max(2, $background['metadata']['interval']));
                $cursor['index'] = $background['loop'] ? $index % $cursor['count'] : min($index, $cursor['count'] - 1);
            }

            return $cursor;
        }
        $background = $state->background;
        if ((! $state->snapshot || ($state->snapshot['kind'] ?? null) === 'lower_third') && ($background['kind'] ?? null) === 'presentation' && isset($background['metadata']['slides'][0]['section_id'])) {
            return ['type' => 'media', 'id' => $background['id'], 'index' => ($background['page'] ?? 1) - 1,
                'count' => count($background['metadata']['slides']), 'revision' => $state->revision];
        }

        return null;
    }

    private function presentationConfig(string $kind, array $config, array $branding): array
    {
        $background = $config['background'] ?? $branding['background'] ?? '#172239';
        if (in_array($kind, ['song', 'bible'], true)) {
            $background = $branding['worship_background'] ?? $background;
        }

        return [
            'foreground' => $branding['foreground'] ?? '#FFFFFF',
            'accent' => $branding['accent'] ?? '#B89A5A',
            'font_size' => 86,
            ...$config,
            'background' => $background,
            'transparent' => false,
            'layout' => 'full',
        ];
    }

    private function presentationBranding(User $target, StudioState $state): array
    {
        $worship = StudioState::worshipAppearance($target, []);

        return [...($state->branding ?? []), 'worship_background' => $worship['background'] ?? null];
    }

    public function state(Request $request): JsonResponse
    {
        $target = $this->target($request);
        $state = StudioState::forUser($target);

        ProgrammeLink::presence($state);
        $payload = [
            'output_access' => ProgrammeLink::status($state), 'target_name' => $target->name, 'paired' => (bool) $request->session()->get('companion_pairing'),
            'prepared_bible_editions' => $state->prepared_bible_editions,
            'live' => $state->livePayload(), 'cursor' => $this->activeCursor($state),
            'projector_user' => ['id' => $target->id, 'workspace_id' => $target->workspaceId()],
            'projector_token' => $state->output_token,
            'output_url' => ProgrammeLink::address($state), 'projector_url' => route('projector', $state->output_token),
            'pairings' => DB::table('companion_pairings')->where('target_user_id', $request->user()->id)->whereNull('revoked_at')->where('connected_until', '>', now())->get(['id', 'connected_until']),
        ];
        $payload['production_status'] = RemoteProductionStatus::forOutput($state, $payload['live']['background'] ?? null);
        $background = $state->background;
        $payload['presenter_notes'] = [];
        if (($background['kind'] ?? null) === 'presentation') {
            $asset = MediaAsset::where('user_id', $target->workspaceId())->find($background['id']);
            if ($asset && ($asset->metadata['revision'] ?? null) === ($background['metadata']['revision'] ?? null)) {
                $payload['presenter_notes'] = $asset->presenter_notes ?? [];
            }
        }
        if ($request->boolean('include_library', true)) {
            $access = app(WorkspaceAccess::class);
            $payload['can_use_bible'] = $access->allows($target, 'bible') && $access->allows($request->user(), 'bible');
            $payload['can_upload_image'] = $request->user()->workspaceId() === $target->workspaceId() && $access->allows($request->user(), 'video');
            $payload['can_upload_pdf'] = $payload['can_upload_image'] && $access->allows($request->user(), 'file');
            $payload['max_upload_bytes'] = config('media.max_upload_bytes');
            $payload['can_use_ticker'] = $access->allows($target, 'ticker') && $access->allows($request->user(), 'ticker');
            $payload['ticker_groups'] = $payload['can_use_ticker'] ? TickerGroup::where('user_id', $target->workspaceId())->orderBy('name')->get() : [];
            $branding = $this->presentationBranding($target, $state);
            $payload['bible_config'] = $this->presentationConfig('bible', [], $branding);
            $kinds = array_filter(['song', 'excerpt', 'lower_third'], fn (string $kind) => $access->allows($target, $kind) && $access->allows($request->user(), $kind));
            $payload['can_use_lower_third'] = in_array('lower_third', $kinds, true);
            $logo = in_array('lower_third', $kinds, true) ? LogoAsset::workspaceSelection($target)?->url : null;
            $payload['items'] = GraphicItem::where('user_id', $target->workspaceId())->whereIn('kind', $kinds)->latest()->get()
                ->map(fn (GraphicItem $item) => $this->libraryItem($item, $request->user(), $branding, $logo));
            $payload['groups'] = MediaGroup::where('user_id', $target->workspaceId())->orderBy('name')->get(['id', 'name', 'kind']);
            $payload['assets'] = MediaAsset::where('user_id', $target->workspaceId())->where('status', 'ready')->latest()->orderByDesc('id')->get()
                ->map(fn (MediaAsset $asset) => $asset->setAttribute('version', $asset->contentVersion()));
        }

        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    private function libraryItem(GraphicItem $item, User $actor, array $branding, ?string $logo): array
    {
        $config = $item->kind === 'lower_third'
            ? [...($item->config ?? []), 'logo_url' => $logo]
            : $this->presentationConfig($item->kind, $item->config ?? [], $branding);

        return [...$item->toArray(), 'config' => $config, 'version' => $item->contentVersion(),
            'can_edit' => $item->user_id === $actor->workspaceId()];
    }

    public function correct(Request $request, GraphicItem $item): JsonResponse
    {
        $actor = $request->user();
        abort_unless($item->user_id === $actor->workspaceId(), 404);
        app(WorkspaceAccess::class)->requireFeature($actor, $item->kind);
        $data = $request->validate([
            'version' => ['required', 'string', 'size:64'], 'index' => ['required', 'integer', 'between:0,100'],
            ...match ($item->kind) {
                'lower_third' => ['name' => ['required', 'string', 'max:90'], 'subtitle' => ['nullable', 'string', 'max:150']],
                'song' => ['text' => ['required', 'string', 'max:1200']],
                'excerpt' => ['body' => ['required', 'string', 'max:1200']],
                default => abort(422),
            },
        ]);
        $updated = DB::transaction(function () use ($actor, $item, $data): GraphicItem {
            $current = GraphicItem::where('user_id', $actor->workspaceId())->lockForUpdate()->findOrFail($item->id);
            abort_unless($current->contentVersion() === $data['version'], 409, 'The saved item changed. Review the latest version before saving.');
            $field = match ($current->kind) {
                'lower_third' => 'people', 'song' => 'sections', 'excerpt' => 'excerpts',
            };
            $entries = $current->{$field};
            $index = $data['index'] - ($current->kind === 'song' ? 1 : 0);
            abort_unless(isset($entries[$index]), 422, 'Choose an existing entry.');
            if ($current->kind === 'song') {
                $original = array_column($entries, 'text');
                $lyrics = str_replace(["\r\n", "\r"], "\n", $current->lyrics ?? implode("\n\n", $original));
                $offset = 0;
                foreach (array_slice($original, 0, $index + 1) as $text) {
                    $start = strpos($lyrics, $text, $offset);
                    abort_if($start === false, 422, 'Open this arrangement in Studio to edit it.');
                    $offset = $start + strlen($text);
                }
                $lyrics = substr_replace($lyrics, $data['text'], $start, strlen($original[$index]));
                $original[$index] = $data['text'];
                abort_unless(array_column(SongLyrics::sections($lyrics), 'text') === $original, 422, 'Keep the correction on one slide. Use Studio to change the arrangement.');
                $current->lyrics = $lyrics;
            }
            $entries[$index] = [...$entries[$index], ...match ($current->kind) {
                'lower_third' => ['name' => $data['name'], 'subtitle' => $data['subtitle'] ?? ''],
                'song' => ['text' => $data['text']], 'excerpt' => ['body' => $data['body']],
            }];
            $current->{$field} = $entries;
            $current->save();

            return $current;
        });

        return response()->json($this->libraryItem($updated, $actor, $this->presentationBranding($actor, StudioState::forUser($actor)), $updated->kind === 'lower_third' ? LogoAsset::workspaceSelection($actor)?->url : null));
    }

    public function display(): \Illuminate\Http\Response
    {
        $secret = Str::random(48);
        do {
            $code = strtoupper(Str::random(8));
        } while (! Cache::add('tv-code:'.$code, $secret, now()->addMinutes(5)));

        return response()->view('companion-tv', compact('code', 'secret'))->header('Cache-Control', 'private, no-store');
    }

    public function outputAccess(Request $request): JsonResponse
    {
        $remote = $request->routeIs('companion.output.access');
        $target = $remote ? $this->target($request) : $request->user();
        $state = StudioState::forUser($target);
        if ($request->isMethod('get')) {
            ProgrammeLink::presence($state);

            return response()->json(ProgrammeLink::status($state))->header('Cache-Control', 'no-store');
        }
        $input = $request->validate([
            'deadline' => 'nullable|integer', 'operator' => 'required|integer', 'action' => 'required|in:countdown,cancel,close,reopen',
            'stream' => 'present|nullable|uuid', 'recording' => 'present|nullable|uuid',
            'stop_stream' => 'required|boolean', 'stop_recording' => 'required|boolean',
        ]);
        DB::transaction(function () use ($input, $request, $remote, $target, &$state) {
            if ($remote) {
                abort_unless($this->target($request, true)->is($target), 409);
            }
            $state = StudioState::forUser($target, lock: true);
            $status = ProgrammeLink::status($state);
            abort_unless((int) $input['operator'] === $target->id, 409, 'The output changed.');
            $deadline = (int) $state->output_closing_at;
            if ($input['action'] === 'cancel') {
                if ($deadline && $deadline === ($input['deadline'] ?? null)) {
                    $state->update(['output_closing_at' => null]);
                }

                return;
            }
            abort_unless($input['stream'] === $status['stream'] && $input['recording'] === $status['recording'], 409, 'The output changed. Review it again.');
            $now = now()->getTimestampMs();
            if ($input['action'] === 'countdown') {
                abort_if($status['closed'] || $deadline > $now - 5000, 409, 'Review the current output before starting another countdown.');
                $state->update(['output_closing_at' => $now + 5000]);

                return;
            }
            $close = $input['action'] === 'close';
            if ($close && ($deadline || isset($input['deadline']))) {
                abort_unless($deadline === ($input['deadline'] ?? null) && $now >= $deadline && $now < $deadline + 5000, 409, 'The countdown changed. Review the output again.');
            }
            if ($close) {
                $state->snapshot = null;
                $state->background = null;
                $state->ticker = null;
                $state->prepared_media = null;
                $state->companion_cursor = null;
                if ($state->logo_overlay) {
                    $state->logo_overlay = [...$state->logo_overlay, 'enabled' => false];
                }
                $state->revision++;
            }
            $state->update(['output_closing_at' => null, 'outputs_closed' => $close, 'outputs_until' => now()->addMinutes(15)]);
            if ($close && $input['recording'] && $input['stop_recording']) {
                Cache::put('programme-record-stop-'.$target->id.'-'.$input['recording'], true, 120);
            }
        });
        try {
            event(new LiveStateChanged($state->output_token, ['output_access_changed' => true]));
        } catch (\Throwable $exception) {
            report($exception);
        }
        if ($input['action'] === 'close' && $input['stream'] && $input['stop_stream']) {
            app(ProgrammeEgress::class)->control($state, 'stop', ['expected_generation' => $input['stream']]);
        }

        return response()->json([...ProgrammeLink::status($state->refresh()), 'deadline' => $state->output_closing_at, 'server_time' => now()->getTimestampMs()]);
    }

    public function pairDisplay(Request $request): JsonResponse
    {
        return $this->claimDisplay($request, $this->target($request));
    }

    public function pairStudioDisplay(Request $request): JsonResponse
    {
        return $this->claimDisplay($request, $request->user());
    }

    private function claimDisplay(Request $request, User $target): JsonResponse
    {
        $code = strtoupper($request->validate(['code' => ['required', 'alpha_num:ascii', 'size:8']])['code']);
        $secret = Cache::get('tv-code:'.$code);
        abort_unless($secret, 422, 'This TV code has expired or was already used.');
        $token = StudioState::forUser($target)->output_token;
        abort_unless(Cache::add('tv-display:'.$secret, $token, now()->addMinutes(5)), 422, 'This TV code was already used.');
        Cache::forget('tv-code:'.$code);

        return response()->json(['paired' => true]);
    }

    public function displayStatus(Request $request): JsonResponse
    {
        $secret = $request->header('X-CuePath-Display', '');
        abort_unless(is_string($secret) && preg_match('/^[a-zA-Z0-9]{48}$/D', $secret), 422);
        $token = Cache::get('tv-display:'.$secret);
        $state = $token ? StudioState::where('output_token', $token)->first() : null;

        return response()->json(['projector' => $state ? ProgrammeLink::address($state) : null])->header('Cache-Control', 'private, no-store');
    }

    public function code(Request $request): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'companion');
        $code = strtoupper(Str::random(8));
        DB::table('companion_pairings')->insert(['id' => (string) Str::uuid(), 'target_user_id' => $request->user()->id, 'code_hash' => hash('sha256', $code), 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['code' => $code, 'expires_in' => 300]);
    }

    public function pair(Request $request): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'companion');
        $data = $request->validate(['code' => ['required', 'string', 'size:8']]);
        $pairing = DB::transaction(function () use ($request, $data) {
            $row = DB::table('companion_pairings')->where('code_hash', hash('sha256', strtoupper($data['code'])))->whereNull('claimed_by')->whereNull('revoked_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            $target = $row ? User::find($row->target_user_id) : null;
            abort_unless($target && $target->is_active && $target->workspaceId() === $request->user()->workspaceId(), 422, 'This code is invalid, expired or belongs to another workspace.');
            app(WorkspaceAccess::class)->requireFeature($target, 'companion');
            DB::table('companion_pairings')->where('id', $row->id)->update(['claimed_by' => $request->user()->id, 'connected_until' => now()->addHours(8), 'updated_at' => now()]);

            return $row;
        });
        $request->session()->put('companion_pairing', $pairing->id);

        return response()->json(['paired' => true]);
    }

    public function disconnect(Request $request): JsonResponse
    {
        $id = $request->session()->pull('companion_pairing');
        if ($id) {
            DB::table('companion_pairings')->where('id', $id)->where('claimed_by', $request->user()->id)->update(['revoked_at' => now()]);
        }

        return response()->json(['paired' => false]);
    }

    public function revoke(Request $request, string $pairing): JsonResponse
    {
        abort_unless(DB::table('companion_pairings')->where('id', $pairing)->where('target_user_id', $request->user()->id)->update(['revoked_at' => now()]), 404);

        return response()->json(['revoked' => true]);
    }

    public function control(Request $request): JsonResponse
    {
        $target = $this->target($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['bible', 'item', 'media', 'jump', 'next', 'previous', 'ticker', 'stop_ticker', 'pause_ticker', 'resume_ticker', 'lower_third', 'clear_lower_third', 'clear'])],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'item_id' => ['required_if:action,item,lower_third', 'integer'],
            'image_group_id' => ['sometimes', 'uuid', 'prohibited_unless:action,media'],
            'item_version' => ['required_if:action,item,lower_third', 'string', 'size:64'],
            'playback_id' => ['required_if:action,pause_ticker,resume_ticker,stop_ticker', 'uuid'],
            'asset_id' => ['required_if:action,media', 'uuid'],
            'asset_version' => ['sometimes', 'string', 'size:64'],
            'index' => ['required_if:action,jump', 'integer', 'min:0'],
            'source_type' => ['required_if:action,jump', Rule::in(['item', 'media'])],
            'source_id' => ['required_if:action,jump', 'string', 'max:64'],
            'expected_operator' => ['required', 'integer'],
            'translation' => ['required_if:action,bible', Rule::in(BibleApi::codes())],
            'second_translation' => ['sometimes', 'nullable', 'different:translation', Rule::in(BibleApi::codes())],
            'book' => ['required_if:action,bible', 'regex:/^[A-Z0-9]{3}$/'],
            'chapter' => ['required_if:action,bible', 'regex:/^[A-Z0-9]{3}\.\d{1,3}$/'],
            'verse' => ['required_if:action,bible', 'integer', 'between:1,200'],
            'group_id' => ['required_if:action,ticker', 'uuid'],
            'message_id' => ['sometimes', 'uuid', 'prohibited_unless:action,ticker'],
            'group_revision' => ['required_if:action,ticker', 'integer', 'min:1'],
            'text_width' => ['required_if:action,ticker', 'numeric', 'between:1,5000000'],
            'target_user_id' => ['prohibited'],
        ]);
        abort_unless($target->id === $data['expected_operator'], 409, 'The output changed. Review it before sending.');
        $bibleSlide = null;
        if ($data['action'] === 'bible') {
            $access = app(WorkspaceAccess::class);
            $access->requireFeature($request->user(), 'bible');
            $access->requireFeature($target, 'bible');
            $branding = $this->presentationBranding($target, StudioState::forUser($target));
            $bibleSlide = app(BibleApi::class)->slides([
                'translation' => $data['translation'], 'book' => $data['book'], 'chapter' => $data['chapter'],
                'second_translation' => $data['second_translation'] ?? null,
                'verses' => [$data['verse']],
                'config' => $this->presentationConfig('bible', [], $branding),
            ])[0];
        }
        $state = DB::transaction(function () use ($request, $data, $bibleSlide): StudioState {
            $target = $this->target($request, lockPairing: true);
            abort_unless($target->id === $data['expected_operator'], 409, 'The output changed. Review it before sending.');
            $state = StudioState::forUser($target, lock: true);
            abort_unless($state->revision === $data['expected_revision'], 409, 'The live screen changed. Review it and try again.');
            $cursor = $this->activeCursor($state);
            $navigating = in_array($data['action'], ['jump', 'next', 'previous'], true);
            if ($data['action'] === 'jump') {
                abort_unless($cursor && $cursor['revision'] === $state->revision && $cursor['type'] === $data['source_type'] && (string) $cursor['id'] === $data['source_id'] && $target->id === $data['expected_operator'], 409, 'The live source changed. Close this preview and select the slide again.');
                abort_unless($data['index'] < $cursor['count'], 422, 'This slide is outside the live deck.');
                $data = [...$data, 'action' => $cursor['type'], $cursor['type'] === 'item' ? 'item_id' : 'asset_id' => $cursor['id']];
            } elseif (in_array($data['action'], ['next', 'previous'], true)) {
                abort_unless($cursor && ($cursor['revision'] ?? null) === $state->revision, 409, 'Select content in Remote before advancing it.');
                $data = [...$data, 'action' => $cursor['type'], $cursor['type'] === 'item' ? 'item_id' : 'asset_id' => $cursor['id'], 'index' => $cursor['index'] + ($data['action'] === 'next' ? 1 : -1)];
            }
            if ($data['action'] === 'clear') {
                $state->snapshot = null;
                $state->background = null;
                $state->ticker = null;
                $state->prepared_media = null;
                $state->companion_cursor = null;
            } elseif (in_array($data['action'], ['ticker', 'stop_ticker', 'pause_ticker', 'resume_ticker'], true)) {
                $access = app(WorkspaceAccess::class);
                $access->requireFeature($target, 'ticker');
                $access->requireFeature(request()->user(), 'ticker');
                if ($data['action'] === 'ticker') {
                    $group = TickerGroup::where('user_id', $target->workspaceId())->lockForUpdate()->findOrFail($data['group_id']);
                    abort_unless($group->revision === $data['group_revision'], 409, 'This ticker group changed. Review it before sending.');
                    abort_if(empty($group->messages), 422, 'Add a message before sending this ticker.');
                    $state->ticker = $group->playbackSnapshot($data['text_width'], $data['message_id'] ?? null);
                } else {
                    $ticker = $state->ticker;
                    abort_unless($ticker && $ticker['playback_id'] === $data['playback_id'], 409, 'The ticker changed. Review the active announcement.');
                    if ($data['action'] === 'stop_ticker') {
                        $state->ticker = null;
                    } else {
                        $state->ticker = TickerGroup::changePlayback($ticker, $data['action'] === 'resume_ticker', false);
                    }
                }
                if ($cursor && $cursor['revision'] === $state->revision) {
                    $state->companion_cursor = [...$cursor, 'revision' => $state->revision + 1];
                }
            } elseif (in_array($data['action'], ['lower_third', 'clear_lower_third'], true)) {
                $access = app(WorkspaceAccess::class);
                $access->requireFeature($target, 'lower_third');
                $access->requireFeature(request()->user(), 'lower_third');
                if ($data['action'] === 'clear_lower_third') {
                    abort_unless(($state->snapshot['kind'] ?? null) === 'lower_third', 409, 'The lower third changed. Review Live before clearing.');
                    $state->snapshot = null;
                } else {
                    $item = GraphicItem::where('user_id', $target->workspaceId())->where('kind', 'lower_third')->lockForUpdate()->findOrFail($data['item_id']);
                    abort_unless($item->contentVersion() === $data['item_version'], 409, 'The saved lower third changed. Review it before sending.');
                    $person = $item->people[$data['index'] ?? 0] ?? null;
                    abort_unless($person && trim($person['name']) !== '', 422, 'Choose a speaker before sending.');
                    $logo = LogoAsset::workspaceSelection($target);
                    $state->snapshot = [...($item->config ?? []), 'kind' => 'lower_third', 'name' => $person['name'],
                        'subtitle' => $person['subtitle'] ?? '', 'logo_id' => $logo?->id, 'logo_url' => $logo?->url];
                }
                $state->companion_cursor = ($cursor['type'] ?? null) === 'media' ? [...$cursor, 'revision' => $state->revision + 1] : null;
            } elseif ($data['action'] === 'bible') {
                $right = $data['second_translation'] ?? null;
                $prepared = $state->prepared_bible_editions ?? [];
                abort_if(($right !== null || isset($prepared[1])) && [$data['translation'], $right] !== $prepared,
                    409, 'The prepared Bible editions changed. Review the passage before sending.');
                $state->snapshot = $bibleSlide;
                $state->companion_cursor = null;
            } elseif ($data['action'] === 'item') {
                $item = GraphicItem::where('user_id', $target->workspaceId())->lockForUpdate()->findOrFail($data['item_id']);
                app(WorkspaceAccess::class)->requireFeature(request()->user(), $item->kind);
                $version = $item->contentVersion();
                $reviewedVersion = $navigating ? ($cursor['item_version'] ?? null) : $data['item_version'];
                if ($reviewedVersion !== null) {
                    abort_unless($version === $reviewedVersion, 409, 'The saved item changed. Review it before sending.');
                }
                app(WorkspaceAccess::class)->requireFeature($target, $item->kind);
                $index = $data['index'] ?? 0;
                abort_unless(in_array($item->kind, ['song', 'excerpt'], true), 422, 'Preview the lower third before sending.');
                $config = $this->presentationConfig($item->kind, $item->config ?? [], $this->presentationBranding($target, $state));
                if ($item->kind === 'song') {
                    $slides = [['body' => $item->title, 'reference' => $item->artist ?? '']];
                    foreach ($item->sections ?? [] as $section) {
                        $slides[] = ['body' => $section['text'], 'reference' => ''];
                    }
                } else {
                    $slides = array_map(fn ($entry) => ['body' => $entry['body'], 'reference' => $entry['reference'] ?? ''], $item->excerpts ?? []);
                }
                abort_unless(isset($slides[$index]), 422, 'No more slides in this item.');
                $logo = LogoAsset::workspaceSelection($target);
                $config['logo_id'] = $logo?->id;
                $state->snapshot = ['kind' => $item->kind, ...$config, ...$slides[$index], 'logo_url' => $logo?->url];
                $state->companion_cursor = ['type' => 'item', 'id' => $item->id, 'item_version' => $version, 'index' => $index, 'count' => count($slides), 'revision' => $state->revision + 1];
            } else {
                $imageIds = [];
                $groupIndex = null;
                if ($navigating && isset($cursor['image_ids'])) {
                    $imageIds = $cursor['image_ids'];
                    $groupIndex = $data['index'];
                    abort_unless(isset($imageIds[$groupIndex]), 422, 'No more images in this group.');
                    $data['asset_id'] = $imageIds[$groupIndex];
                    $data['index'] = 0;
                } elseif (isset($data['image_group_id'])) {
                    $group = MediaGroup::where('user_id', $target->workspaceId())->where('kind', 'image')->findOrFail($data['image_group_id']);
                    $imageIds = MediaAsset::where('user_id', $target->workspaceId())->where('group_id', $group->id)
                        ->where('kind', 'image')->where('status', 'ready')->latest()->orderByDesc('id')->pluck('id')->all();
                    $groupIndex = array_search($data['asset_id'], $imageIds, true);
                    abort_if($groupIndex === false, 409, 'This image group changed. Select it again.');
                }
                $asset = MediaAsset::where('user_id', $target->workspaceId())->where('status', 'ready')->lockForUpdate()->findOrFail($data['asset_id']);
                if (isset($data['asset_version'])) {
                    abort_unless($asset->contentVersion() === $data['asset_version'], 409, 'The asset changed. Review it before sending.');
                }
                $feature = in_array($asset->kind, ['pdf', 'slides', 'docx', 'presentation'], true) ? 'file' : 'video';
                app(WorkspaceAccess::class)->requireFeature($target, $feature);
                app(WorkspaceAccess::class)->requireFeature(request()->user(), $feature);
                $index = $data['index'] ?? 0;
                $metadata = $asset->metadata ?? [];
                if ($asset->kind === 'slideshow') {
                    $ids = $metadata['image_ids'] ?? [];
                    $images = MediaAsset::where('user_id', $target->workspaceId())->where('kind', 'image')->where('status', 'ready')->whereIn('id', $ids)->get()->keyBy('id');
                    abort_unless(count($ids) && count($ids) === $images->count(), 422, 'Some slideshow images are missing.');
                    $metadata['slides'] = array_map(fn ($id) => $images[$id]->only('id', 'title', 'source', 'url'), $ids);
                    $metadata['automatic'] = true;
                }
                $count = $asset->kind === 'slideshow' ? count($metadata['slides']) : ($metadata['pages'] ?? 1);
                abort_unless($index >= 0 && $index < $count, 422, 'No more pages in this document.');
                $state->background = [...$asset->only('id', 'title', 'kind', 'source', 'url'), 'metadata' => $metadata, 'page' => $index + 1, 'playback_id' => (string) Str::uuid(), 'playing' => in_array($asset->kind, ['video', 'slideshow'], true), 'position' => $asset->kind === 'slideshow' ? $index * $metadata['interval'] : 0, 'anchor_at' => now()->getTimestampMs(), 'loop' => $asset->kind === 'slideshow' && ($metadata['loop'] ?? false), 'muted' => (bool) ($metadata['mute_on_take'] ?? false), 'volume' => 1, 'fit' => 'contain', 'opaque' => true];
                if (! $navigating || ($state->snapshot['kind'] ?? null) !== 'lower_third') {
                    $state->snapshot = null;
                }
                $state->companion_cursor = ['type' => 'media', 'id' => $asset->id, 'index' => $index, 'count' => $count, 'revision' => $state->revision + 1];
                if ($imageIds) {
                    $state->companion_cursor = [...$state->companion_cursor, 'id' => $navigating ? $cursor['id'] : $data['image_group_id'],
                        'index' => $groupIndex, 'count' => count($imageIds), 'image_ids' => $imageIds];
                }
            }
            if (in_array($data['action'], ['bible', 'item'], true)) {
                $state->background = null;
                $state->prepared_media = null;
            }
            if (in_array($data['action'], ['bible', 'item', 'media', 'lower_third', 'ticker'], true)) {
                $state->openOutputsForLive();
            }
            $state->revision++;
            $state->save();

            return $state;
        });
        try {
            event(new LiveStateChanged($state->output_token, $state->livePayload()));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['live' => $state->livePayload(), 'cursor' => $this->activeCursor($state)]);
    }
}
