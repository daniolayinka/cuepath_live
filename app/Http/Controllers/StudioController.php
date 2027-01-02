<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\Http\Requests\GraphicRequest;
use App\Models\GraphicItem;
use App\Models\LogoAsset;
use App\Models\StudioState;
use App\Models\User;
use App\PreviewComposition;
use App\ProgrammeLink;
use App\RemoteProductionStatus;
use App\SongLyrics;
use App\StudioAudioTransport;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudioController extends Controller
{
    public function index(Request $request): Response
    {
        $state = StudioState::forUser();

        ProgrammeLink::presence($state);

        return Inertia::render('Studio', [...$this->libraryData($request->user()), 'branding' => StudioState::forUser(User::findOrFail($request->user()->workspaceId()))->branding, 'live' => $state->livePayload(), 'outputToken' => $state->output_token, 'outputUrl' => ProgrammeLink::address($state), 'tvUrl' => route('companion.tv'), 'preparedBibleEditions' => $state->prepared_bible_editions, 'tvPairUrl' => route('studio.display.pair'), 'castReceiverId' => config('services.cast.receiver_id'), 'localRecordingEnabled' => (bool) config('programme-stream.local_recording'), 'settings' => OutputController::reverbSettings()]);
    }

    public function library(Request $request): JsonResponse
    {
        if ($request->boolean('studio_presence')) {
            RemoteProductionStatus::observe($request->user()->id, 'studio', 'Connected');
        }

        return response()->json([...$this->libraryData($request->user()), 'worshipBackground' => StudioState::worshipAppearance($request->user(), [])['background'] ?? null, 'liveInputsAllowed' => app(WorkspaceAccess::class)->allows($request->user(), 'live_inputs')]);
    }

    public function setWorshipBackground(Request $request): JsonResponse
    {
        $data = $request->validate(['background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'source' => ['required', Rule::in(['song', 'bible'])]]);
        app(WorkspaceAccess::class)->requireFeature($request->user(), $data['source']);
        DB::transaction(function () use ($request, $data) {
            $owner = User::findOrFail($request->user()->workspaceId());
            $state = StudioState::forUser($owner, lock: true);
            $state->branding = [...($state->branding ?? StudioState::defaultBranding()), 'worship_background' => $data['background']];
            $state->save();
        });

        return response()->json(['background' => $data['background']]);
    }

    public function saveReceipt(Request $request, string $receipt): JsonResponse
    {
        $user = $request->user();
        $confirmed = DB::table('studio_save_receipts')
            ->where('user_id', $user->id)
            ->where('workspace_id', $user->workspaceId())
            ->where('request_id', $receipt)
            ->exists();

        return response()->json(['confirmed' => $confirmed])->header('Cache-Control', 'private, no-store');
    }

    private function libraryData(User $user): array
    {
        if (! app(WorkspaceAccess::class)->paid($user)) {
            return ['canSelectLogo' => false, 'audioTransportAvailable' => false, 'songBookmarks' => [], 'items' => [], 'logos' => []];
        }

        return [
            'canSelectLogo' => app(WorkspaceAccess::class)->allows($user, 'branding'),
            'branding' => StudioState::forUser(User::findOrFail($user->workspaceId()))->branding,
            'audioTransportAvailable' => app(StudioAudioTransport::class)->configured(),
            'songBookmarks' => DB::table('song_bookmarks')->where('user_id', $user->id)->pluck('graphic_item_id'),
            'items' => GraphicItem::where('user_id', $user->workspaceId())->latest('updated_at')->get(),
            'logos' => LogoAsset::where('user_id', $user->workspaceId())->latest()->get(),
        ];
    }

    public function bookmark(Request $request, GraphicItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->workspaceId(), 404);
        $data = $request->validate(['bookmarked' => ['required', 'boolean']]);
        $query = DB::table('song_bookmarks')->where('user_id', $request->user()->id)->where('graphic_item_id', $item->id);
        if ($data['bookmarked']) {
            DB::table('song_bookmarks')->insertOrIgnore(['user_id' => $request->user()->id, 'graphic_item_id' => $item->id]);
        } else {
            $query->delete();
        }

        return response()->json(['bookmarked' => $data['bookmarked']]);
    }

    public function store(GraphicRequest $request): JsonResponse
    {
        return response()->json(GraphicItem::create([...$request->safe()->except(['section_index', 'person_index', 'excerpt_index']), 'user_id' => $request->user()->workspaceId()]), 201);
    }

    public function update(GraphicRequest $request, GraphicItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->workspaceId(), 404);
        $item->update([...$request->safe()->except(['section_index', 'person_index', 'excerpt_index']), 'user_id' => $request->user()->workspaceId()]);

        return response()->json($item);
    }

    public function updateGroupContent(GraphicRequest $request, GraphicItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->workspaceId() && in_array($item->kind, ['excerpt', 'lower_third'], true) && $request->validated('kind') === $item->kind, 404);
        $item->update($request->safe()->only(['title', 'people', 'excerpts']));

        return response()->json($item);
    }

    public function updateAppearance(GraphicRequest $request, GraphicItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->workspaceId() && $item->kind === $request->validated('kind'), 404);
        $item->update(['config' => $request->validated('config')]);

        return response()->json($item);
    }

    public function updateSongContent(Request $request, GraphicItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->workspaceId() && $item->kind === 'song', 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'artist' => ['nullable', 'string', 'max:150'],
            'lyrics' => ['required', 'string', 'max:120200'],
            'config' => ['prohibited'],
        ]);
        $saved = DB::transaction(function () use ($item, $data) {
            $current = GraphicItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $lyrics = str_replace(["\r\n", "\r"], "\n", $data['lyrics']);
            $sections = SongLyrics::sections($lyrics, $current->sections ?? []);
            Validator::make(['sections' => $sections], [
                'sections' => ['required', 'array', 'min:1', 'max:100'],
                'sections.*.label' => ['required', 'string', 'max:60'],
                'sections.*.text' => ['required', 'string', 'max:1200'],
            ])->validate();
            $current->update(['title' => $data['title'], 'artist' => $data['artist'] ?? '', 'lyrics' => $lyrics, 'sections' => $sections]);

            return $current;
        });

        return response()->json($saved);
    }

    public function destroy(Request $request, GraphicItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->workspaceId(), 404);
        $item->delete();

        return response()->json(['ok' => true]);
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate(['logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:max_width=4096,max_height=4096']]);
        $file = $request->file('logo');
        $logo = LogoAsset::create(['user_id' => $request->user()->workspaceId(), 'name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 120, ''), 'path' => $file->store('logos', 'public')]);

        return response()->json($logo, 201);
    }

    public function publish(GraphicRequest $request): JsonResponse
    {
        $data = $request->validated();
        $config = $data['config'];
        $config['name'] = $config['name'] ?? '';
        $config['subtitle'] = $config['subtitle'] ?? '';
        $config['body'] = $config['body'] ?? '';
        $config['reference'] = $config['reference'] ?? '';
        if ($data['kind'] === 'lower_third' && array_key_exists('people', $data)) {
            $person = $data['people'][$data['person_index'] ?? 0] ?? null;
            if ($person === null) {
                throw ValidationException::withMessages(['person' => 'Add and select a name before sending this group to Live.']);
            }
            $config['name'] = $person['name'];
            $config['subtitle'] = $person['subtitle'] ?? '';
        }
        if ($data['kind'] === 'excerpt' && array_key_exists('excerpts', $data)) {
            $excerpt = $data['excerpts'][$data['excerpt_index'] ?? 0] ?? null;
            if ($excerpt === null) {
                throw ValidationException::withMessages(['excerpt' => 'Add and select an excerpt before sending this group to Live.']);
            }
            $config['body'] = $excerpt['body'];
            $config['reference'] = $excerpt['reference'] ?? '';
        }
        if ($data['kind'] === 'song') {
            $index = $data['section_index'] ?? 0;
            $hasTitleSlide = array_key_exists('lyrics', $data);
            $config['body'] = $hasTitleSlide && $index === 0 ? $data['title'] : ($data['sections'][$hasTitleSlide ? $index - 1 : $index]['text'] ?? '');
            $config['reference'] = $hasTitleSlide && $index === 0 ? ($data['artist'] ?? '') : '';
        }
        if (trim($data['kind'] === 'lower_third' ? $config['name'] : $config['body']) === '') {
            throw ValidationException::withMessages(['content' => 'Add text before sending this item to Live.']);
        }
        $logo = LogoAsset::workspaceSelection($request->user());
        $config['logo_id'] = $logo?->id;
        $config['logo_url'] = $logo?->url;
        $state = DB::transaction(function () use ($data, $config, $request) {
            $state = StudioState::forUser(lock: true);
            if ($data['kind'] === 'song') {
                $config = StudioState::worshipAppearance($request->user(), $config);
            }
            $state->snapshot = ['kind' => $data['kind'], ...$config];
            app(PreviewComposition::class)->apply($request, $state);
            $state->openOutputsForLive();
            $state->revision++;
            $state->save();

            return $state;
        });
        $this->notify($state);

        return response()->json($state->livePayload());
    }

    public function clear(): JsonResponse
    {
        $state = DB::transaction(function () {
            $state = StudioState::forUser(lock: true);
            $state->snapshot = null;
            $state->revision++;
            $state->save();

            return $state;
        });
        $this->notify($state);

        return response()->json($state->livePayload());
    }

    private function saveAppearance(StudioState $state): void
    {
        $cursor = $state->companion_cursor;
        if ($cursor !== null && ($cursor['revision'] ?? null) === $state->revision) {
            $state->companion_cursor = [...$cursor, 'revision' => $state->revision + 1];
        }
        $state->revision++;
        $state->save();
    }

    public function setLogoOverlay(Request $request): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'branding');
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'logo_id' => ['nullable', 'required_if:enabled,true', 'integer', Rule::exists('logo_assets', 'id')->where('user_id', $request->user()->workspaceId())],
            'corner' => ['required', Rule::in(['top-left', 'top-right', 'bottom-left', 'bottom-right'])],
            'avoid_ticker' => ['required', 'boolean'],
        ]);
        $state = DB::transaction(function () use ($data, $request) {
            $state = StudioState::forUser(lock: true);
            $logo = isset($data['logo_id']) ? LogoAsset::where('user_id', $request->user()->workspaceId())->findOrFail($data['logo_id']) : null;
            if ($data['enabled']) {
                $state->openOutputsForLive();
            }
            $state->logo_overlay = [...$data, 'url' => $logo?->url];
            $this->saveAppearance($state);

            return $state;
        });
        $this->notify($state);

        return response()->json($state->livePayload());
    }

    public function selectLogo(Request $request): JsonResponse
    {
        $ownerId = $request->user()->workspaceId();
        $data = $request->validate(['target' => ['sometimes', Rule::in(['presentation'])], 'logo_id' => ['present', 'nullable', 'integer', Rule::exists('logo_assets', 'id')->where('user_id', $ownerId)]]);
        $branding = DB::transaction(function () use ($ownerId, $data) {
            $state = StudioState::forUser(User::findOrFail($ownerId), lock: true);
            $branding = $state->branding ?? StudioState::defaultBranding();
            $branding['logo_id'] = $data['logo_id'];
            $state->branding = $branding;
            $state->save();

            return $state->branding;
        });

        return response()->json(['branding' => $branding]);
    }

    public function branding(Request $request): JsonResponse
    {
        $section = $request->validate(['section' => ['sometimes', Rule::in(['brand', 'transitions'])]])['section'] ?? null;
        $rules = [];
        if ($section !== 'transitions') {
            $rules = ['name' => ['required', 'string', 'max:100'], 'background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'foreground' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'logo_id' => ['nullable', 'integer', Rule::exists('logo_assets', 'id')->where('user_id', $request->user()->workspaceId())]];
        }
        if ($section !== 'brand') {
            $rules += ['fade_ms' => ['required', 'integer', 'between:100,1500'], 'reduced_motion' => ['required', 'boolean']];
        }
        $data = $request->validate($rules);
        $state = DB::transaction(function () use ($data) {
            $state = StudioState::forUser(lock: true);
            $shared = StudioState::forUser(User::findOrFail(auth()->user()->workspaceId()), lock: true);
            if (isset($data['name'])) {
                $branding = $shared->branding ?? StudioState::defaultBranding();
                $shared->branding = [...$branding, ...collect($data)->except(['fade_ms', 'reduced_motion'])->all()];
                $shared->save();
            }
            $state->branding = $shared->branding;
            if (isset($data['fade_ms'])) {
                $state->fade_ms = $data['fade_ms'];
                $state->reduced_motion = $data['reduced_motion'];
            }
            $this->saveAppearance($state);

            return $state;
        });
        $this->notify($state);

        return response()->json(['branding' => $state->branding, ...$state->livePayload()]);
    }

    public function regenerate(): JsonResponse
    {
        [$old, $state] = DB::transaction(function () {
            $state = StudioState::forUser(lock: true);
            $old = $state->output_token;
            $state->output_token = Str::random(64);
            $state->revision++;
            $state->save();

            return [$old, $state];
        });
        try {
            event(new LiveStateChanged($old, [], true));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['token' => $state->output_token, 'url' => ProgrammeLink::address($state)]);
    }

    private function notify(StudioState $state): void
    {
        try {
            event(new LiveStateChanged($state->output_token, $state->livePayload()));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
