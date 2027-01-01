<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Models\GraphicItem;
use App\Models\LogoAsset;
use App\Models\MediaAsset;
use App\Models\MediaGroup;
use App\Models\StudioState;
use App\Models\TickerGroup;
use App\Models\User;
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

    private function target(Request $request): User
    {
        $user = $request->user();
        app(WorkspaceAccess::class)->requireFeature($user, 'companion');
        $id = $request->session()->get('companion_pairing');
        if (! $id) {
            return $user;
        }
        $pairing = DB::table('companion_pairings')->where('id', $id)->where('claimed_by', $user->id)->whereNull('revoked_at')->where('connected_until', '>', now())->first();
        $target = $pairing ? User::find($pairing->target_user_id) : null;
        abort_unless($target && $target->is_active && $target->workspaceId() === $user->workspaceId(), 409, 'The paired session ended. Disconnect and pair again, or use your own output.');
        app(WorkspaceAccess::class)->requireFeature($target, 'companion');

        return $target;
    }

    public function state(Request $request): JsonResponse
    {
        $target = $this->target($request);
        $state = StudioState::forUser($target);

        $payload = [
            'target_name' => $target->name, 'paired' => (bool) $request->session()->get('companion_pairing'),
            'live' => $state->livePayload(), 'cursor' => $state->companion_cursor,
            'projector_user' => ['id' => $target->id, 'workspace_id' => $target->workspaceId()],
            'projector_token' => $state->output_token,
            'output_url' => route('output', $state->output_token), 'projector_url' => route('projector', $state->output_token),
            'pairings' => DB::table('companion_pairings')->where('target_user_id', $request->user()->id)->whereNull('revoked_at')->where('connected_until', '>', now())->get(['id', 'connected_until']),
        ];
        if ($request->boolean('include_library', true)) {
            $access = app(WorkspaceAccess::class);
            $payload['can_use_ticker'] = $access->allows($target, 'ticker') && $access->allows($request->user(), 'ticker');
            $payload['ticker_groups'] = $payload['can_use_ticker'] ? TickerGroup::where('user_id', $target->workspaceId())->orderBy('name')->get() : [];
            $payload['items'] = GraphicItem::where('user_id', $target->workspaceId())->whereIn('kind', ['song', 'excerpt', 'lower_third'])->latest()->get();
            $payload['groups'] = MediaGroup::where('user_id', $target->workspaceId())->orderBy('name')->get(['id', 'name', 'kind']);
            $payload['assets'] = MediaAsset::where('user_id', $target->workspaceId())->where('status', 'ready')->latest()->get();
        }

        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    public function display(): \Illuminate\Http\Response
    {
        $secret = Str::random(48);
        do {
            $code = strtoupper(Str::random(8));
        } while (! Cache::add('tv-code:'.$code, $secret, now()->addMinutes(5)));

        return response()->view('companion-tv', compact('code', 'secret'))->header('Cache-Control', 'private, no-store');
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

        return response()->json(['projector' => $token ? route('projector', ['token' => $token, 'display' => 1]) : null])->header('Cache-Control', 'private, no-store');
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
            'action' => ['required', Rule::in(['item', 'media', 'jump', 'next', 'previous', 'ticker', 'stop_ticker', 'clear'])],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'item_id' => ['required_if:action,item', 'integer'],
            'asset_id' => ['required_if:action,media', 'uuid'],
            'index' => ['required_if:action,jump', 'integer', 'min:0'],
            'source_type' => ['required_if:action,jump', Rule::in(['item', 'media'])],
            'source_id' => ['required_if:action,jump', 'string', 'max:64'],
            'expected_operator' => ['required_if:action,jump', 'integer'],
            'group_id' => ['required_if:action,ticker', 'uuid'],
            'group_revision' => ['required_if:action,ticker', 'integer', 'min:1'],
            'text_width' => ['required_if:action,ticker', 'numeric', 'between:1,5000000'],
            'target_user_id' => ['prohibited'],
        ]);
        $state = DB::transaction(function () use ($target, $data): StudioState {
            $state = StudioState::forUser($target, lock: true);
            abort_unless($state->revision === $data['expected_revision'], 409, 'The live screen changed. Review it and try again.');
            $cursor = $state->companion_cursor;
            if ($data['action'] === 'jump') {
                abort_unless($cursor && $cursor['revision'] === $state->revision && $cursor['type'] === $data['source_type'] && (string) $cursor['id'] === $data['source_id'] && $target->id === $data['expected_operator'], 409, 'The live source changed. Close this preview and select the slide again.');
                abort_unless($data['index'] < $cursor['count'], 422, 'This slide is outside the live deck.');
                $data = [...$data, 'action' => $cursor['type'], $cursor['type'] === 'item' ? 'item_id' : 'asset_id' => $cursor['id']];
            } elseif (in_array($data['action'], ['next', 'previous'], true)) {
                abort_unless($cursor && ($cursor['revision'] ?? null) === $state->revision, 409, 'Select content in the companion before advancing it.');
                $data = [...$data, 'action' => $cursor['type'], $cursor['type'] === 'item' ? 'item_id' : 'asset_id' => $cursor['id'], 'index' => $cursor['index'] + ($data['action'] === 'next' ? 1 : -1)];
            }
            if ($data['action'] === 'clear') {
                $state->snapshot = null;
                $state->background = null;
                $state->ticker = null;
                $state->prepared_media = null;
                $state->companion_cursor = null;
            } elseif (in_array($data['action'], ['ticker', 'stop_ticker'], true)) {
                $access = app(WorkspaceAccess::class);
                $access->requireFeature($target, 'ticker');
                $access->requireFeature(request()->user(), 'ticker');
                if ($data['action'] === 'ticker') {
                    $group = TickerGroup::where('user_id', $target->workspaceId())->lockForUpdate()->findOrFail($data['group_id']);
                    abort_unless($group->revision === $data['group_revision'], 409, 'This ticker group changed. Review it before sending.');
                    abort_if(empty($group->messages), 422, 'Add a message before sending this ticker.');
                    $state->ticker = $group->playbackSnapshot($data['text_width']);
                } else {
                    $state->ticker = null;
                }
                if ($cursor && $cursor['revision'] === $state->revision) {
                    $state->companion_cursor = [...$cursor, 'revision' => $state->revision + 1];
                }
            } elseif ($data['action'] === 'item') {
                $item = GraphicItem::where('user_id', $target->workspaceId())->findOrFail($data['item_id']);
                app(WorkspaceAccess::class)->requireFeature($target, $item->kind);
                $index = $data['index'] ?? 0;
                $config = $item->config;
                if ($item->kind === 'song') {
                    $config = StudioState::worshipAppearance($target, $config);
                    $slides = [['body' => $item->title, 'reference' => $item->artist ?? '']];
                    foreach ($item->sections ?? [] as $section) {
                        $slides[] = ['body' => $section['text'], 'reference' => ''];
                    }
                } elseif ($item->kind === 'excerpt') {
                    $slides = array_map(fn ($entry) => ['body' => $entry['body'], 'reference' => $entry['reference'] ?? ''], $item->excerpts ?? []);
                } else {
                    abort_unless($item->kind === 'lower_third', 422);
                    $slides = array_map(fn ($entry) => ['name' => $entry['name'], 'subtitle' => $entry['subtitle'] ?? ''], $item->people ?? []);
                }
                abort_unless(isset($slides[$index]), 422, 'No more slides in this item.');
                $logo = LogoAsset::workspaceSelection($target);
                $config['logo_id'] = $logo?->id;
                $state->snapshot = ['kind' => $item->kind, ...$config, ...$slides[$index], 'logo_url' => $logo?->url];
                $state->companion_cursor = ['type' => 'item', 'id' => $item->id, 'index' => $index, 'count' => count($slides), 'revision' => $state->revision + 1];
            } else {
                $asset = MediaAsset::where('user_id', $target->workspaceId())->where('status', 'ready')->findOrFail($data['asset_id']);
                $index = $data['index'] ?? 0;
                $metadata = $asset->metadata ?? [];
                if ($asset->kind === 'slideshow') {
                    $ids = $metadata['image_ids'] ?? [];
                    $images = MediaAsset::where('user_id', $target->workspaceId())->where('kind', 'image')->where('status', 'ready')->whereIn('id', $ids)->get()->keyBy('id');
                    abort_unless(count($ids) && count($ids) === $images->count(), 422, 'Some slideshow images are missing.');
                    $metadata['slides'] = array_map(fn ($id) => $images[$id]->only('id', 'title', 'source', 'url'), $ids);
                    $metadata['automatic'] = false;
                }
                $count = $asset->kind === 'slideshow' ? count($metadata['slides']) : ($metadata['pages'] ?? 1);
                abort_unless($index >= 0 && $index < $count, 422, 'No more pages in this document.');
                $state->background = [...$asset->only('id', 'title', 'kind', 'source', 'url'), 'metadata' => $metadata, 'page' => $index + 1, 'playback_id' => (string) Str::uuid(), 'playing' => $asset->kind === 'video', 'position' => $asset->kind === 'slideshow' ? $index * $metadata['interval'] : 0, 'anchor_at' => (int) round(microtime(true) * 1000), 'loop' => false, 'muted' => false, 'volume' => 1, 'fit' => 'contain'];
                $state->snapshot = null;
                $state->companion_cursor = ['type' => 'media', 'id' => $asset->id, 'index' => $index, 'count' => $count, 'revision' => $state->revision + 1];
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

        return response()->json(['live' => $state->livePayload(), 'cursor' => $state->companion_cursor]);
    }
}
