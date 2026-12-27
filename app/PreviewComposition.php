<?php

namespace App;

use App\Models\MediaAsset;
use App\Models\StudioState;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PreviewComposition
{
    public function apply(Request $request, StudioState $state): void
    {
        if (! $request->exists('composition')) {
            return;
        }
        $data = $request->validate([
            'composition' => ['required', 'array:background,clear_text,text_style,clear_ticker,background_fit'],
            'composition.text_style' => ['sometimes', 'array:transparent,layout'],
            'composition.text_style.transparent' => ['required_with:composition.text_style', 'boolean'],
            'composition.text_style.layout' => ['required_with:composition.text_style', Rule::in(['full', 'left', 'right', 'quarter', 'lower'])],
            'composition.clear_ticker' => ['sometimes', 'boolean'],
            'composition.background_fit' => ['sometimes', Rule::in(['contain', 'cover'])],
            'composition.clear_text' => ['sometimes', 'boolean'],
            'composition.background' => ['sometimes', 'nullable', 'array:asset_id,input_id,fit,page,position,playing,loop,muted,volume'],
            'composition.background.asset_id' => [Rule::requiredIf($request->input('composition.background') !== null && ! $request->filled('composition.background.input_id')), 'uuid'],
            'composition.background.input_id' => ['sometimes', 'uuid', 'prohibits:composition.background.asset_id'],
            'composition.background.fit' => ['required_with:composition.background', Rule::in(['contain', 'cover'])],
            'composition.background.page' => ['sometimes', 'integer', 'between:1,2000'],
            'composition.background.position' => ['sometimes', 'numeric', 'between:0,864000'],
            'composition.background.playing' => ['sometimes', 'boolean'],
            'composition.background.loop' => ['sometimes', 'boolean'],
            'composition.background.muted' => ['sometimes', 'boolean'],
            'composition.background.volume' => ['sometimes', 'numeric', 'between:0,1'],
        ])['composition'];
        if (array_key_exists('background', $data)) {
            if ($data['background'] === null) {
                $state->background = null;
            } elseif (isset($data['background']['input_id'])) {
                app(WorkspaceAccess::class)->requireFeature($request->user(), 'live_inputs');
                abort_unless(($state->background['kind'] ?? null) === 'live_input' && ($state->background['id'] ?? null) === $data['background']['input_id'] && ($state->background['status'] ?? null) === 'live', 409, 'Send the prepared live input Live before applying it beneath graphics.');
                $state->background = [...$state->background, 'fit' => $data['background']['fit'], 'hidden' => false];
            } else {
                app(WorkspaceAccess::class)->requireFeature($request->user(), 'video');
                $asset = MediaAsset::where('user_id', $request->user()->workspaceId())->whereKey($data['background']['asset_id'])->where('status', 'ready')->firstOrFail();
                $selection = $data['background'];
                $page = $selection['page'] ?? 1;
                abort_if(in_array($asset->kind, ['pdf', 'docx'], true) && $page > ($asset->metadata['pages'] ?? 2000), 422, 'Choose an available document page.');
                $resolved = app(MediaBackground::class)->forAsset($asset);
                // Reusing the current source must not restart a video/slideshow
                // every time the operator sends another line of text.
                if (($state->background['id'] ?? null) === $asset->id) {
                    $state->background = [...$state->background, 'fit' => $selection['fit'], 'page' => $page, 'hidden' => false];
                } else {
                    $state->background = [...$resolved, 'fit' => $selection['fit'], 'playback_id' => (string) Str::uuid(), 'playing' => $selection['playing'] ?? false, 'position' => $selection['position'] ?? 0, 'anchor_at' => (int) round(microtime(true) * 1000), 'page' => $page, 'loop' => $selection['loop'] ?? ($asset->metadata['loop'] ?? false), 'muted' => $selection['muted'] ?? true, 'volume' => $selection['volume'] ?? 1, 'hidden' => false];
                }
            }
        }
        if ($state->background && isset($data['background_fit'])) {
            $state->background = [...$state->background, 'fit' => $data['background_fit']];
        }
        if ($data['clear_ticker'] ?? false) {
            $state->ticker = null;
        }
        if ($state->snapshot && isset($data['text_style'])) {
            $state->snapshot = [...$state->snapshot, ...$data['text_style']];
        }
        if ($data['clear_text'] ?? false) {
            $state->snapshot = null;
        }
    }
}
