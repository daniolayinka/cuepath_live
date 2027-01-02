<?php

namespace App\Http\Controllers;

use App\Jobs\ConvertWordSlides;
use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\User;
use App\R2MediaStorage;
use App\WordPresentation;
use App\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WordSlidesController extends Controller
{
    public function branding(Request $request, WordPresentation $presentations): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');

        return response()->json($presentations->branding($request->user()));
    }

    public function store(Request $request, R2MediaStorage $storage, WordPresentation $presentations): JsonResponse
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        abort_unless($storage->configured(), 503, 'Connect document storage before converting.');
        $connection = config('word-slides.queue_connection');
        abort_unless(in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis', 'sqs', 'beanstalkd'], true), 503, 'Word conversion needs an asynchronous documents queue and a running worker.');
        $data = $request->validate([
            'document' => ['required', 'file', 'extensions:docx', 'max:'.config('word-slides.max_upload_kb')],
            'group_id' => ['required', 'uuid', Rule::exists('media_groups', 'id')->where('user_id', $request->user()->workspaceId())->where('kind', 'file')],
            ...$this->designRules(),
        ]);
        $asset = DB::transaction(function () use ($request, $data, $presentations): MediaAsset {
            User::whereKey($request->user()->workspaceId())->lockForUpdate()->firstOrFail();
            abort_if(MediaAsset::where('user_id', $request->user()->workspaceId())->where('kind', 'presentation')->where('status', 'processing')->exists(), 429, 'Wait for your current Word conversion to finish or cancel it.');
            $access = app(WorkspaceAccess::class);
            abort_if($access->usedStorage($request->user()) + $request->file('document')->getSize() > $access->storageLimit($request->user()), 422, 'Your workspace storage allowance has been reached.');
            $design = [...$presentations->branding($request->user()), ...collect($data)->only(['template', 'appearance', 'primary', 'accent'])->all()];

            return MediaAsset::create(['user_id' => $request->user()->workspaceId(), 'group_id' => $data['group_id'], 'kind' => 'presentation', 'source' => 'native', 'status' => 'processing', 'title' => mb_substr(pathinfo($request->file('document')->getClientOriginalName(), PATHINFO_FILENAME), 0, 160), 'metadata' => $design, 'size' => $request->file('document')->getSize()]);
        });
        try {
            $directory = storage_path('app/private/word-slides/'.$asset->id);
            File::ensureDirectoryExists($directory, 0700);
            File::copy($request->file('document')->getRealPath(), $directory.'/source.docx');
            ConvertWordSlides::dispatch($asset->id, $asset->user_id);
        } catch (\Throwable $exception) {
            File::deleteDirectory(storage_path('app/private/word-slides/'.$asset->id));
            $asset->delete();
            throw $exception;
        }

        return response()->json($asset, 202);
    }

    private function designRules(): array
    {
        return ['template' => ['required', Rule::in(['editorial', 'signal'])], 'appearance' => ['required', Rule::in(['light', 'dark'])], 'primary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']];
    }

    private function authorizePresentation(Request $request, MediaAsset $asset): void
    {
        app(WorkspaceAccess::class)->requireFeature($request->user(), 'file');
        abort_unless($asset->user_id === $request->user()->workspaceId() && $asset->source === 'native' && $asset->kind === 'presentation', 404);
    }

    public function show(Request $request, MediaAsset $mediaAsset, WordPresentation $presentations): JsonResponse
    {
        $this->authorizePresentation($request, $mediaAsset);

        return response()->json([...$mediaAsset->toArray(), 'metadata' => $presentations->payload($mediaAsset), 'presenter_notes' => $mediaAsset->presenter_notes ?? []])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, MediaAsset $mediaAsset, WordPresentation $presentations): JsonResponse
    {
        $this->authorizePresentation($request, $mediaAsset);
        abort_unless(in_array($mediaAsset->status, ['review', 'ready'], true), 409, 'Wait for conversion to finish.');
        abort_if(strlen($request->getContent()) > 4000000, 422, 'This presentation exceeds the editing payload limit.');
        $refs = array_keys($mediaAsset->metadata['assets'] ?? []);
        $data = $request->validate([
            ...$this->designRules(),
            'title' => ['required', 'string', 'max:200000'],
            'slides' => ['required', 'array', 'min:1'],
            'presenter_notes' => ['sometimes', 'array'],
            'presenter_notes.*' => ['nullable', 'string', 'max:200000'],
            'slides.*.section_id' => ['sometimes', 'uuid'],
            'slides.*' => ['array:id,title,layout,cover_style,blocks,image_ref,section_id'],
            'slides.*.id' => ['required', 'uuid', 'distinct'],
            'slides.*.title' => ['present', 'nullable', 'string', 'max:200000'],
            'slides.*.layout' => ['required', Rule::in(['cover', 'cover-image', 'image-background', 'content', 'image', 'content-list', 'lists'])],
            'slides.*.cover_style' => ['required', Rule::in(['split', 'background'])],
            'slides.*.image_ref' => ['sometimes', 'nullable', Rule::in($refs)],
            'slides.*.blocks' => ['present', 'array'],
            'slides.*.blocks.*' => ['array:type,heading,role,list,runs,ref,caption,floating'],
            'slides.*.blocks.*.type' => ['required', Rule::in(['text', 'image'])],
            'slides.*.blocks.*.heading' => ['sometimes', 'nullable', 'integer', 'between:1,9'],
            'slides.*.blocks.*.role' => ['sometimes', 'nullable', Rule::in(['title', 'subtitle', 'caption'])],
            'slides.*.blocks.*.list' => ['sometimes', 'nullable', 'array:id,level,format,start,pattern,label'],
            'slides.*.blocks.*.list.level' => ['sometimes', 'integer', 'between:0,8'],
            'slides.*.blocks.*.list.label' => ['sometimes', 'string', 'max:100'],
            'slides.*.blocks.*.ref' => ['required_if:slides.*.blocks.*.type,image', Rule::in($refs)],
            'slides.*.blocks.*.runs' => ['required_if:slides.*.blocks.*.type,text', 'array'],
            'slides.*.blocks.*.runs.*' => ['array:text,bold,italic'],
            'slides.*.blocks.*.runs.*.text' => ['present', 'nullable', 'string', 'max:200000'],
            'slides.*.blocks.*.runs.*.bold' => ['sometimes', 'boolean'],
            'slides.*.blocks.*.runs.*.italic' => ['sometimes', 'boolean'],
            'slides.*.blocks.*.caption' => ['sometimes', 'array'],
            'slides.*.blocks.*.caption.*' => ['array:text,bold,italic'],
            'slides.*.blocks.*.caption.*.text' => ['required', 'string', 'max:200000'],
            'slides.*.blocks.*.caption.*.bold' => ['sometimes', 'boolean'],
            'slides.*.blocks.*.caption.*.italic' => ['sometimes', 'boolean'],
            'slides.*.blocks.*.floating' => ['sometimes', 'boolean'],
        ]);
        foreach ($data['slides'] as &$slide) {
            $slide['title'] ??= '';
            foreach ($slide['blocks'] as &$block) {
                foreach ($block['runs'] ?? [] as $index => $run) {
                    $block['runs'][$index]['text'] ??= '';
                }
            }
            unset($block);
            abort_if(count(array_filter($slide['blocks'], fn (array $block): bool => $block['type'] === 'image')) > 1, 422, 'Keep each image on its own slide with its related text.');
        }
        unset($slide);
        $notes = array_intersect_key($data['presenter_notes'] ?? $mediaAsset->presenter_notes ?? [], array_flip(array_column($data['slides'], 'section_id')));
        unset($data['presenter_notes']);
        $metadata = [...$mediaAsset->metadata, ...$data, 'pages' => count($data['slides']), 'revision' => (string) Str::uuid()];
        unset($metadata['logo_id'], $metadata['logo_url']);
        DB::transaction(function () use ($mediaAsset, $metadata, $request, $notes): void {
            User::whereKey($request->user()->workspaceId())->lockForUpdate()->firstOrFail();
            $current = MediaAsset::lockForUpdate()->findOrFail($mediaAsset->id);
            abort_unless(in_array($current->status, ['review', 'ready'], true), 409, 'This presentation is no longer available.');
            $size = strlen(json_encode($notes, JSON_THROW_ON_ERROR)) + strlen(json_encode($metadata, JSON_THROW_ON_ERROR)) + array_sum(array_column($metadata['assets'] ?? [], 'size'));
            $access = app(WorkspaceAccess::class);
            abort_if($access->usedStorage($request->user()) - $current->size + $size > $access->storageLimit($request->user()), 422, 'Your workspace storage allowance has been reached.');
            $current->update(['title' => mb_substr($metadata['title'], 0, 160), 'status' => 'ready', 'presenter_notes' => $notes, 'metadata' => $metadata, 'size' => $size]);
        });

        return $this->show($request, $mediaAsset->fresh(), $presentations);
    }

    public function image(Request $request, MediaAsset $mediaAsset, string $ref): RedirectResponse
    {
        $this->authorizePresentation($request, $mediaAsset);
        abort_unless(isset($mediaAsset->metadata['assets'][$ref]), 404);

        return $this->imageRedirect($mediaAsset, $ref);
    }

    public function output(string $token, MediaAsset $mediaAsset, string $ref): RedirectResponse
    {
        $state = StudioState::where('output_token', $token)->firstOrFail();
        $user = User::findOrFail($state->user_id);
        app(WorkspaceAccess::class)->requireFeature($user, 'file');
        abort_unless($user->workspaceId() === $mediaAsset->user_id && $mediaAsset->source === 'native' && $mediaAsset->kind === 'presentation', 404);
        $permitted = false;
        foreach ([$state->background, $state->prepared_media] as $media) {
            if (($media['id'] ?? null) === $mediaAsset->id && isset($media['metadata']['assets'][$ref])) {
                $permitted = true;
            }
        }
        abort_unless($permitted, 404);

        return $this->imageRedirect($mediaAsset, $ref);
    }

    private function imageRedirect(MediaAsset $asset, string $ref): RedirectResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $ref), 404);
        $image = new MediaAsset(['path' => 'workspaces/'.$asset->user_id.'/presentations/'.$asset->id.'/'.$ref, 'content_type' => $asset->metadata['assets'][$ref]['mime'] ?? 'image/webp']);

        return redirect()->away(app(R2MediaStorage::class)->playback($image))->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
