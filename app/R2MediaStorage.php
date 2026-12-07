<?php

namespace App;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class R2MediaStorage
{
    public function configured(): bool
    {
        foreach (['key', 'secret', 'bucket', 'endpoint'] as $field) {
            if (! config('filesystems.disks.r2.'.$field)) {
                return false;
            }
        }

        return true;
    }

    public function upload(MediaAsset $asset): array
    {
        abort_unless($this->configured(), 503, 'Connect a Cloudflare R2 bucket before uploading.');
        $signed = Storage::disk('r2')->temporaryUploadUrl($asset->path, now()->addMinutes(15), ['ContentType' => $asset->content_type]);
        $signed['headers'] = array_filter($signed['headers'], fn ($key) => ! in_array(strtolower($key), ['host', 'content-length']), ARRAY_FILTER_USE_KEY);

        return $signed;
    }

    public function verify(MediaAsset $asset): bool
    {
        return Storage::disk('r2')->exists($asset->path) && Storage::disk('r2')->size($asset->path) === $asset->size && Storage::disk('r2')->mimeType($asset->path) === $asset->content_type;
    }

    public function playback(MediaAsset $asset): string
    {
        $key = 'media.playback.'.hash('sha256', json_encode([$asset->path, $asset->updated_at, config('filesystems.disks.r2')]));

        return Cache::remember($key, now()->addHours(10), fn () => Storage::disk('r2')->temporaryUrl($asset->path, now()->addHours(12), ['ResponseContentType' => $asset->content_type, 'ResponseCacheControl' => 'private, max-age=3600']));
    }
}
