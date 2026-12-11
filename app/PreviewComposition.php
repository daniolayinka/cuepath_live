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
            'composition.background' => ['sometimes', 'nullable', 'array:asset_id,fit'],
            'composition.background.asset_id' => ['required_with:composition.background', 'uuid'],
            'composition.background.fit' => ['required_with:composition.background', Rule::in(['contain', 'cover'])],
        ])['composition'];
        if (array_key_exists('background', $data)) {
            if ($data['background'] === null) {
                $state->background = null;
            } else {
                app(WorkspaceAccess::class)->requireFeature($request->user(), 'video');
                $asset = MediaAsset::where('user_id', $request->user()->workspaceId())->whereKey($data['background']['asset_id'])->where('kind', 'image')->where('status', 'ready')->firstOrFail();
                $state->background = [...$asset->only('id', 'title', 'kind', 'source', 'url', 'metadata'), 'fit' => $data['background']['fit'], 'playback_id' => (string) Str::uuid(), 'playing' => false, 'position' => 0, 'anchor_at' => (int) round(microtime(true) * 1000), 'page' => 1, 'loop' => false, 'muted' => true, 'volume' => 1, 'hidden' => false];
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
