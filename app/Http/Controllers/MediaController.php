<?php

namespace App\Http\Controllers;

use App\Events\LiveStateChanged;
use App\MediaBackground;
use App\Models\MediaAsset;
use App\Models\MediaGroup;
use App\Models\StudioState;
use App\Models\User;
use App\PreviewComposition;
use App\R2MediaStorage;
use App\WorkspaceAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class MediaController extends Controller
{
    public function index(Request $request, R2MediaStorage $storage): JsonResponse
    {
        return response()->json(['assets' => MediaAsset::where('user_id', $request->user()->workspaceId())->latest()->get()->map(function (MediaAsset $asset): MediaAsset {
            if ($asset->kind === 'presentation') {
                $asset->metadata = [...Arr::except($asset->metadata ?? [], ['slides', 'assets', 'logo_id', 'logo_url']), 'native_summary' => true];
            }

            return $asset;
        }), 'groups' => MediaGroup::where('user_id', $request->user()->workspaceId())->orderBy('name')->get(), 'cloud_ready' => $storage->configured(), 'max_upload_bytes' => config('media.max_upload_bytes'), 'library_limit_bytes' => app(WorkspaceAccess::class)->storageLimit($request->user())]);
    }

    public function createGroup(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'kind' => ['required', Rule::in(['video', 'image', 'slideshow', 'file'])]]);

        return response()->json(MediaGroup::create([...$data, 'user_id' => $request->user()->workspaceId()]), 201);
    }

    public function renameGroup(Request $request, MediaGroup $mediaGroup): JsonResponse
    {
        abort_unless($mediaGroup->user_id === $request->user()->workspaceId(), 404);
        $mediaGroup->update($request->validate(['name' => ['required', 'string', 'max:160']]));

        return response()->json($mediaGroup);
    }

    public function deleteGroup(Request $request, MediaGroup $mediaGroup): JsonResponse
    {
        abort_unless($mediaGroup->user_id === $request->user()->workspaceId(), 404);
        $data = $request->validate(['delete_items' => ['required', 'accepted'], 'expected_count' => ['required', 'integer', 'min:0']]);
        $assets = DB::transaction(function () use ($mediaGroup, $data): Collection {
            User::whereKey($mediaGroup->user_id)->lockForUpdate()->firstOrFail();
            MediaGroup::lockForUpdate()->findOrFail($mediaGroup->id);
            $assets = MediaAsset::where('group_id', $mediaGroup->id)->orderBy('id')->lockForUpdate()->get();
            abort_unless($assets->count() === $data['expected_count'], 409, 'This group changed. Review its current item count before deleting it.');
            abort_if($assets->contains(fn (MediaAsset $asset): bool => $asset->user_id !== $mediaGroup->user_id), 409, 'This group contains an item with inconsistent workspace ownership. No items were deleted.');
            $this->assertGroupCanBeDeleted($assets->modelKeys());
            abort_if($assets->contains(fn (MediaAsset $asset): bool => in_array($asset->status, ['uploading', 'processing'], true)), 409, 'Finish or cancel active uploads and conversions before deleting this group.');
            MediaAsset::whereIn('id', $assets->modelKeys())->update(['status' => 'deleting']);

            return $assets;
        });
        try {
            foreach ($assets->sortBy(fn (MediaAsset $asset): int => $asset->kind === 'slideshow' ? 0 : 1) as $asset) {
                $this->destroy($request, $asset);
            }
            DB::transaction(function () use ($mediaGroup): void {
                MediaGroup::lockForUpdate()->findOrFail($mediaGroup->id);
                abort_if(MediaAsset::where('group_id', $mediaGroup->id)->exists(), 409, 'New items were added while deleting. The group and remaining items were kept; review them before retrying.');
                $mediaGroup->delete();
            });
        } catch (\Throwable $exception) {
            report($exception);
            abort(503, 'Deletion did not finish. Some items may already be deleted; the group and remaining items were kept. Refresh and retry.');
        }

        return response()->json(['ok' => true, 'deleted_items' => $assets->count()]);
    }

    /** @param list<string> $ids */
    private function assertGroupCanBeDeleted(array $ids): void
    {
        foreach (StudioState::whereNotNull('background')->orWhereNotNull('prepared_media')->get() as $state) {
            abort_if(in_array($state->background['id'] ?? null, $ids, true), 409, 'This group contains live media. Stop that background before deleting the group.');
            foreach ([$state->background, $state->prepared_media] as $media) {
                if (in_array($media['id'] ?? null, $ids, true)) {
                    continue;
                }
                abort_if(count(array_intersect($ids, array_column($media['metadata']['slides'] ?? [], 'id'))) > 0, 409, 'An item in this group is needed by a live or prepared slideshow. Stop or change that slideshow before deleting this group.');
            }
        }
        $paths = MediaAsset::whereIn('id', $ids)->where('source', 'r2')->whereNotNull('path')->pluck('path');
        abort_if($paths->isNotEmpty() && MediaAsset::select('path')->whereIn('path', $paths)->groupBy('path')->havingRaw('COUNT(*) > 1')->exists(), 409, 'A stored file in this group is shared by another library item. Remove that reference before deleting the group.');
        foreach (MediaAsset::where('kind', 'slideshow')->whereNotIn('id', $ids)->get() as $slideshow) {
            abort_if(count(array_intersect($ids, $slideshow->metadata['image_ids'] ?? [])) > 0, 409, 'An image in this group is used by another saved slideshow. Remove that reference before deleting the group.');
        }
    }

    public function move(Request $request, MediaAsset $mediaAsset): JsonResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        $data = $request->validate(['group_id' => ['required', 'uuid']]);

        return DB::transaction(function () use ($request, $mediaAsset, $data): JsonResponse {
            User::whereKey($mediaAsset->user_id)->lockForUpdate()->firstOrFail();
            $current = MediaAsset::lockForUpdate()->findOrFail($mediaAsset->id);
            abort_if($current->status === 'deleting', 409, 'This item is being deleted.');
            $this->validateGroup($request, $data['group_id'], $current->kind);
            $current->update($data);

            return response()->json($current);
        });
    }

    public function renameAsset(Request $request, MediaAsset $mediaAsset): JsonResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        $mediaAsset->update($request->validate(['title' => ['required', 'string', 'max:160']]));

        return response()->json($mediaAsset);
    }

    private function validateGroup(Request $request, string $id, string $assetKind): void
    {
        $kinds = match ($assetKind) {
            'pdf', 'slides', 'docx', 'presentation' => ['file'],
            'image' => ['image', 'slideshow'],
            default => [$assetKind],
        };
        abort_unless(MediaGroup::whereKey($id)->where('user_id', $request->user()->workspaceId())->whereIn('kind', $kinds)->exists(), 422, 'Choose a group for this media type.');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['group_id' => ['required', 'uuid'], 'title' => ['required', 'string', 'max:160'], 'kind' => ['required', Rule::in(['video', 'image', 'pdf', 'slides'])], 'url' => ['required', 'url:https', 'max:2048']]);
        $host = strtolower(parse_url($data['url'], PHP_URL_HOST) ?? '');
        $path = parse_url($data['url'], PHP_URL_PATH) ?? '';
        $source = 'url';
        $metadata = [];
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com'])) {
            parse_str(parse_url($data['url'], PHP_URL_QUERY) ?? '', $query);
            $id = $host === 'youtu.be' ? trim($path, '/') : ($query['v'] ?? (preg_match('~/(?:embed|shorts|live)/([^/]+)~', $path, $matches) ? $matches[1] : ''));
            if (! preg_match('/^[a-zA-Z0-9_-]{11}$/', $id)) {
                throw ValidationException::withMessages(['url' => 'Enter a valid YouTube video link.']);
            }
            $source = 'youtube';
            $data['kind'] = 'video';
            $metadata = ['video_id' => $id];
        } elseif ($data['kind'] === 'slides') {
            if ($host !== 'docs.google.com' || ! preg_match('~^/presentation/d/e/([a-zA-Z0-9_-]+)/~', $path, $matches)) {
                throw ValidationException::withMessages(['url' => 'Use the published Google Slides link from File → Share → Publish to web.']);
            }
            $source = 'slides';
            $data['url'] = 'https://docs.google.com/presentation/d/e/'.$matches[1].'/embed?start=false&loop=false&delayms=60000&rm=minimal';
        }
        $this->validateGroup($request, $data['group_id'], $data['kind']);
        $asset = MediaAsset::create([...$data, 'source' => $source, 'status' => 'ready', 'metadata' => $metadata, 'user_id' => $request->user()->workspaceId()]);

        return response()->json($asset, 201);
    }

    public function saveSlideshow(Request $request, ?MediaAsset $mediaAsset = null): JsonResponse
    {
        if ($mediaAsset) {
            $this->authorizeAsset($request, $mediaAsset);
            abort_unless($mediaAsset->kind === 'slideshow', 422);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'group_id' => ['required', 'uuid'],
            'images' => ['required', 'array', 'min:1', 'max:100'],
            'images.*' => ['required', 'uuid', 'distinct'],
            'interval' => ['required', 'numeric', 'between:2,300'],
            'automatic' => ['required', 'boolean'],
            'loop' => ['required', 'boolean'],
            'transition' => ['required', Rule::in(['cut', 'fade', 'zoom-dissolve', 'push'])],
        ]);
        $this->validateGroup($request, $data['group_id'], 'slideshow');

        return DB::transaction(function () use ($request, $data, $mediaAsset): JsonResponse {
            User::whereKey($request->user()->workspaceId())->lockForUpdate()->firstOrFail();
            if ($mediaAsset) {
                abort_if(MediaAsset::lockForUpdate()->findOrFail($mediaAsset->id)->status === 'deleting', 409, 'This slideshow is being deleted.');
            }
            $images = MediaAsset::where('user_id', $request->user()->workspaceId())->where('kind', 'image')->where('status', 'ready')->whereIn('id', $data['images'])->get()->keyBy('id');
            abort_unless($images->count() === count($data['images']), 422, 'Choose available images from your workspace.');
            $values = [
                'title' => $data['title'], 'group_id' => $data['group_id'],
                'kind' => 'slideshow', 'source' => 'slideshow', 'status' => 'ready',
                'user_id' => $request->user()->workspaceId(),
                'metadata' => ['image_ids' => $data['images'], 'interval' => $data['interval'], 'automatic' => $data['automatic'], 'loop' => $data['loop'], 'transition' => $data['transition']],
            ];
            if ($mediaAsset) {
                $mediaAsset->update($values);
            } else {
                $mediaAsset = MediaAsset::create($values);
            }

            return response()->json($mediaAsset, $mediaAsset->wasRecentlyCreated ? 201 : 200);
        });
    }

    public function prepare(Request $request): JsonResponse
    {
        $data = $request->validate(['asset_id' => ['required', 'uuid']]);
        $asset = MediaAsset::findOrFail($data['asset_id']);
        $this->authorizeAsset($request, $asset);
        if ($asset->kind === 'presentation') {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        }
        abort_unless($asset->status === 'ready', 422);
        $background = app(MediaBackground::class)->forAsset($asset);
        $state = DB::transaction(function () use ($background, $asset): StudioState {
            User::whereKey($asset->user_id)->lockForUpdate()->firstOrFail();
            $asset = MediaAsset::lockForUpdate()->find($asset->id);
            abort_unless($asset?->status === 'ready', 409, 'This media is no longer available.');
            $state = StudioState::forUser(lock: true);
            if (($state->prepared_media ?? []) !== $background) {
                $state->prepared_media = $background;
                $state->revision++;
                $state->save();
            }

            return $state;
        });

        return $this->changed($state);
    }

    public function prepareUpload(Request $request, R2MediaStorage $storage): JsonResponse
    {
        abort_unless($storage->configured(), 503, 'Connect Cloudflare R2 in the server environment before uploading.');
        $data = $request->validate([
            'group_id' => ['required', 'uuid'], 'title' => ['required', 'string', 'max:160'],
            'content_type' => ['required', Rule::in(config('media.allowed_mimes'))],
            'size' => ['required', 'integer', 'min:1', 'max:'.config('media.max_upload_bytes')],
            'upload_request_id' => ['sometimes', 'uuid'],
        ]);
        $kind = str_starts_with($data['content_type'], 'video/') ? 'video' : (str_starts_with($data['content_type'], 'image/') ? 'image' : 'pdf');
        if ($kind === 'pdf') {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        }
        $this->validateGroup($request, $data['group_id'], $kind);
        $workspaceId = $request->user()->workspaceId();
        $asset = DB::transaction(function () use ($data, $kind, $request, $workspaceId): MediaAsset {
            User::lockForUpdate()->findOrFail($workspaceId);
            $id = isset($data['upload_request_id'])
                ? Uuid::uuid5(Uuid::NAMESPACE_URL, "cuepath/upload/{$workspaceId}/{$data['upload_request_id']}")->toString()
                : null;
            if ($id && ($existing = MediaAsset::find($id))) {
                abort_unless($existing->user_id === $workspaceId && $existing->group_id === $data['group_id']
                    && $existing->content_type === $data['content_type'] && $existing->size === (int) $data['size']
                    && $existing->title === $data['title'] && in_array($existing->status, ['ready', 'uploading'], true),
                    409, 'This upload changed. Choose the file again.');

                return $existing;
            }
            $access = app(WorkspaceAccess::class);
            abort_if($access->usedStorage($request->user()) + $data['size'] > $access->storageLimit($request->user()), 422, 'Your workspace media storage allowance has been reached. Remove unused assets before uploading.');
            $asset = new MediaAsset([...Arr::except($data, ['upload_request_id']), 'kind' => $kind, 'source' => 'r2', 'status' => 'uploading', 'user_id' => $workspaceId]);
            if ($id) {
                $asset->id = $id;
            }
            $asset->save();
            $asset->update(['path' => 'workspaces/'.$workspaceId.'/media/'.$asset->id]);

            return $asset;
        });
        if ($asset->status === 'ready') {
            return response()->json(['asset' => [...$asset->toArray(), 'version' => $asset->contentVersion()]]);
        }
        if (! $asset->wasRecentlyCreated && $storage->verify($asset)) {
            return response()->json(['asset' => $asset, 'transferred' => true]);
        }

        return response()->json(['asset' => $asset, ...$storage->upload($asset)], $asset->wasRecentlyCreated ? 201 : 200);
    }

    public function resumeUpload(Request $request, MediaAsset $mediaAsset, R2MediaStorage $storage): JsonResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        if ($mediaAsset->kind === 'pdf') {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        }
        abort_unless($mediaAsset->source === 'r2' && $mediaAsset->status === 'uploading', 422);

        return response()->json(['asset' => $mediaAsset, ...$storage->upload($mediaAsset)]);
    }

    public function completeUpload(Request $request, MediaAsset $mediaAsset, R2MediaStorage $storage): JsonResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        if ($mediaAsset->kind === 'pdf') {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        }
        abort_unless($mediaAsset->source === 'r2', 422);
        abort_if(in_array($mediaAsset->kind, ['docx', 'presentation'], true) || isset($mediaAsset->metadata['original_format']), 422, 'Converted documents cannot be completed through the media upload endpoint.');
        $metadata = $request->validate(['duration' => ['nullable', 'numeric', 'min:0', 'max:864000'], 'pages' => ['nullable', 'integer', 'between:1,2000']]);
        abort_unless($storage->verify($mediaAsset), 422, 'The upload is incomplete or its size/type differs. Retry the upload.');
        $mediaAsset->update(['status' => 'ready', 'metadata' => $metadata]);

        return response()->json([...$mediaAsset->toArray(), 'version' => $mediaAsset->contentVersion()]);
    }

    public function metadata(Request $request, MediaAsset $mediaAsset): JsonResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        if (in_array($mediaAsset->kind, ['docx', 'presentation'], true) || isset($mediaAsset->metadata['original_format'])) {
            return response()->json($mediaAsset);
        }
        $data = $request->validate(['duration' => ['sometimes', 'numeric', 'min:0', 'max:864000'], 'pages' => ['sometimes', 'integer', 'between:1,2000'], 'mute_on_take' => ['sometimes', 'boolean']]);
        abort_if(isset($data['mute_on_take']) && $mediaAsset->kind !== 'video', 422, 'Choose a video to set its audio.');
        $mediaAsset = DB::transaction(function () use ($mediaAsset, $data): MediaAsset {
            $asset = MediaAsset::lockForUpdate()->findOrFail($mediaAsset->id);
            $asset->update(['metadata' => [...($asset->metadata ?? []), ...$data]]);

            return $asset;
        });

        return response()->json($mediaAsset);
    }

    public function preview(Request $request, MediaAsset $mediaAsset, R2MediaStorage $storage): RedirectResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        abort_unless($mediaAsset->source === 'r2' && $mediaAsset->status === 'ready', 404);

        return redirect()->away($storage->playback($mediaAsset))->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function output(string $token, MediaAsset $mediaAsset, R2MediaStorage $storage): RedirectResponse
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();
        $viewer = User::findOrFail($state->user_id);
        app(WorkspaceAccess::class)->requireFeature($viewer, 'video');
        abort_unless($mediaAsset->user_id === $viewer->workspaceId(), 404);
        $permitted = false;
        foreach ([$state->background, $state->prepared_media] as $media) {
            if (($media['id'] ?? null) === $mediaAsset->id || in_array($mediaAsset->id, array_column($media['metadata']['slides'] ?? [], 'id'), true)) {
                $permitted = true;
            }
        }
        abort_unless($permitted && $mediaAsset->source === 'r2' && $mediaAsset->status === 'ready', 404);

        return redirect()->away($storage->playback($mediaAsset))->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function publish(Request $request): JsonResponse
    {
        $data = $request->validate(['asset_id' => ['required', 'uuid'], 'take_request_id' => ['sometimes', 'uuid'], 'keep_graphics' => ['sometimes', 'boolean'], 'position' => ['sometimes', 'numeric', 'between:0,864000'], 'playing' => ['sometimes', 'boolean'], 'page' => ['sometimes', 'integer', 'between:1,2000'], 'loop' => ['sometimes', 'boolean'], 'muted' => ['sometimes', 'boolean'], 'volume' => ['sometimes', 'numeric', 'between:0,1'], 'fit' => ['sometimes', Rule::in(['contain', 'cover'])]]);
        $asset = MediaAsset::findOrFail($data['asset_id']);
        $this->authorizeAsset($request, $asset);
        if ($asset->kind === 'presentation') {
            app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        }
        abort_unless($asset->status === 'ready', 422, 'Finish uploading before sending this asset to Live.');
        if (in_array($asset->kind, ['pdf', 'docx', 'presentation'], true) && isset($asset->metadata['pages'])) {
            abort_if(($data['page'] ?? 1) > $asset->metadata['pages'], 422, 'Choose an available PDF page.');
        }
        $background = app(MediaBackground::class)->forAsset($asset);
        $state = DB::transaction(function () use ($asset, $data, $background, $request): StudioState {
            User::whereKey($asset->user_id)->lockForUpdate()->firstOrFail();
            $asset = MediaAsset::lockForUpdate()->find($asset->id);
            abort_unless($asset?->status === 'ready', 409, 'This media is no longer available.');
            $state = StudioState::forUser(lock: true);
            if (array_key_exists('keep_graphics', $data)) {
                $state->snapshot = $data['keep_graphics'] && $state->snapshot
                    ? [...$state->snapshot, 'transparent' => true]
                    : null;
            }
            $state->background = [...$background, 'playback_id' => (string) Str::uuid(), 'playing' => $data['playing'] ?? false, 'position' => $data['position'] ?? 0, 'anchor_at' => (int) round(microtime(true) * 1000), 'page' => $data['page'] ?? 1, 'loop' => $data['loop'] ?? ($asset->metadata['loop'] ?? false), 'muted' => $data['muted'] ?? (bool) ($asset->metadata['mute_on_take'] ?? false), 'volume' => $data['volume'] ?? 1, 'fit' => $data['fit'] ?? 'contain'];
            if (isset($data['take_request_id'])) {
                $state->background = [...$state->background, 'take_request_id' => $data['take_request_id']];
            }
            app(PreviewComposition::class)->apply($request, $state);
            $state->openOutputsForLive();
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function control(Request $request): JsonResponse
    {
        $data = $request->validate(['asset_id' => ['required', 'uuid'], 'playback_id' => ['required', 'uuid'], 'action' => ['required', Rule::in(['play', 'pause', 'seek', 'settings', 'page'])], 'direction' => ['sometimes', Rule::in(['forward', 'reverse'])], 'position' => ['required_if:action,seek', 'numeric', 'between:0,864000'], 'page' => ['required_if:action,page', 'integer', 'between:1,2000'], 'loop' => ['sometimes', 'boolean'], 'muted' => ['sometimes', 'boolean'], 'volume' => ['sometimes', 'numeric', 'between:0,1'], 'hidden' => ['sometimes', 'boolean'], 'fit' => ['sometimes', Rule::in(['contain', 'cover'])]]);
        $asset = MediaAsset::findOrFail($data['asset_id']);
        $this->authorizeAsset($request, $asset);
        $state = DB::transaction(function () use ($data, $asset): StudioState {
            $state = StudioState::forUser(lock: true);
            $background = $state->background;
            abort_unless(($background['id'] ?? null) === $asset->id && ($background['playback_id'] ?? null) === $data['playback_id'], 409, 'The live media has changed. Refresh its controls.');
            $now = (int) round(microtime(true) * 1000);
            $position = $background['position'] + ($background['playing'] ? max(0, $now - $background['anchor_at']) / 1000 : 0);
            $duration = $asset->kind === 'slideshow' ? count($background['metadata']['slides']) * $background['metadata']['interval'] : ($asset->metadata['duration'] ?? null);
            if ($duration > 0) {
                $position = $background['loop'] ? fmod($position, $duration) : min($position, $duration);
                if ($data['action'] === 'play' && ! $background['loop'] && $position >= $duration - 0.08) {
                    $position = 0;
                }
            }
            foreach (['loop', 'muted', 'volume', 'fit', 'hidden'] as $key) {
                if (array_key_exists($key, $data)) {
                    $background[$key] = $data[$key];
                }
            }
            $background['position'] = $data['action'] === 'seek' ? $data['position'] : $position;
            $background['anchor_at'] = $now;
            if (in_array($data['action'], ['play', 'pause'])) {
                $background['playing'] = $data['action'] === 'play';
            }
            if ($data['action'] === 'page') {
                abort_unless(in_array($asset->kind, ['pdf', 'docx', 'presentation', 'slides', 'slideshow']), 422);
                abort_if($data['page'] > ($asset->kind === 'slideshow' ? count($background['metadata']['slides']) : ($background['metadata']['pages'] ?? 2000)), 422);
                if ($asset->kind === 'slideshow') {
                    $background['slide_direction'] = $data['direction'] ?? null;
                    $background['position'] = ($data['page'] - 1) * $background['metadata']['interval'];
                }
                $background['page'] = $data['page'];
            }
            $state->background = $background;
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function stop(Request $request): JsonResponse
    {
        $request->validate(['playback_id' => ['sometimes', 'required', 'uuid']]);
        $state = DB::transaction(function () use ($request): StudioState {
            $state = StudioState::forUser(lock: true);
            if ($request->has('playback_id')) {
                abort_unless(($state->background['playback_id'] ?? null) === $request->input('playback_id'), 409, 'The live playback has changed. Check the current clip before stopping it.');
            }
            if (($state->background['kind'] ?? null) === 'live_input') {
                app(WorkspaceAccess::class)->requireFeature($request->user(), 'video');
            } elseif (isset($state->background['id'])) {
                $this->authorizeAsset($request, MediaAsset::findOrFail($state->background['id']));
            }
            if (($state->prepared_media['id'] ?? null) === ($state->background['id'] ?? null)) {
                $state->prepared_media = null;
            }
            $state->background = null;
            $state->revision++;
            $state->save();

            return $state;
        });

        return $this->changed($state);
    }

    public function destroy(Request $request, MediaAsset $mediaAsset): JsonResponse
    {
        $this->authorizeAsset($request, $mediaAsset);
        $mediaAsset = DB::transaction(function () use ($mediaAsset): MediaAsset {
            User::whereKey($mediaAsset->user_id)->lockForUpdate()->firstOrFail();
            $current = MediaAsset::lockForUpdate()->findOrFail($mediaAsset->id);
            $this->assertGroupCanBeDeleted([$current->id]);
            $current->update(['status' => 'deleting']);
            StudioState::where('prepared_media->id', $current->id)->update(['prepared_media' => null, 'revision' => DB::raw('revision + 1')]);

            return $current;
        });
        if ($mediaAsset->kind === 'presentation' && $mediaAsset->source === 'native') {
            abort_unless(Storage::disk('r2')->deleteDirectory('workspaces/'.$mediaAsset->user_id.'/presentations/'.$mediaAsset->id), 503, 'Image cleanup did not finish. The item is unavailable and can be deleted again to retry.');
            $directory = storage_path('app/private/word-slides/'.$mediaAsset->id);
            abort_if(is_dir($directory) && ! File::deleteDirectory($directory), 503, 'Temporary file cleanup did not finish. Retry deleting this item.');
        } elseif ($mediaAsset->source === 'r2') {
            abort_unless(Storage::disk('r2')->delete($mediaAsset->path), 503, 'File cleanup did not finish. The item is unavailable and can be deleted again to retry.');
        }
        $mediaAsset->delete();

        return response()->json(['ok' => true]);
    }

    private function authorizeAsset(Request $request, MediaAsset $asset): void
    {
        abort_unless($asset->user_id === $request->user()->workspaceId(), 404);
    }

    private function changed(StudioState $state): JsonResponse
    {
        $payload = $state->livePayload();
        $token = $state->output_token;
        defer(function () use ($token, $payload): void {
            try {
                event(new LiveStateChanged($token, $payload));
            } catch (\Throwable $exception) {
                report($exception);
            }
        });

        return response()->json($payload);
    }
}
