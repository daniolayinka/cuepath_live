<?php

namespace App;

use App\Models\MediaAsset;

class MediaBackground
{
    public function forAsset(MediaAsset $asset): array
    {
        $metadata = $asset->metadata ?? [];
        if ($asset->kind === 'presentation') {
            $metadata = app(WordPresentation::class)->payload($asset);
        }
        if ($asset->kind === 'slideshow') {
            $ids = $metadata['image_ids'] ?? [];
            $images = MediaAsset::where('user_id', $asset->user_id)->where('kind', 'image')->where('status', 'ready')->whereIn('id', $ids)->get()->keyBy('id');
            abort_unless(count($ids) > 0 && $images->count() === count($ids), 422, 'Some slideshow images are unavailable. Edit the slideshow before sending it live.');
            $metadata['slides'] = array_map(fn ($id) => $images[$id]->only('id', 'title', 'source', 'url'), $ids);
        }

        return ['id' => $asset->id, 'title' => $asset->title, 'kind' => $asset->kind, 'source' => $asset->source, 'url' => $asset->url, 'metadata' => $metadata];
    }
}
