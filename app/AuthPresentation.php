<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use stdClass;

class AuthPresentation
{
    public const SLUG = 'auth-presentation';

    public const SLOTS = [
        'scripture' => 'Scripture', 'lyrics' => 'Lyrics', 'live_graphics' => 'Live Graphics',
        'transcription' => 'Transcription', 'capture_card' => 'Capture card / webcam',
        'remote_link' => 'Remote link', 'audio_input' => 'Audio input',
    ];

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = ['auth_images' => ['present', 'array:'.implode(',', array_keys(self::SLOTS))]];
        foreach (self::SLOTS as $slot => $label) {
            $rules['auth_images.'.$slot] = ['sometimes', 'array:asset_id,alt'];
            $rules['auth_images.'.$slot.'.asset_id'] = ['nullable', 'uuid', 'exists:editorial_assets,id'];
            $rules['auth_images.'.$slot.'.alt'] = ['required_with:auth_images.'.$slot.'.asset_id', 'nullable', 'string', 'max:300'];
        }

        return $rules;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function defaults(array $data): array
    {
        if (($data['slug'] ?? '') === self::SLUG) {
            foreach (self::SLOTS as $slot => $label) {
                $data['auth_images'][$slot] ??= ['asset_id' => null, 'alt' => ''];
            }
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    public function validateImages(array $data): void
    {
        if (($data['slug'] ?? '') !== self::SLUG) {
            return;
        }
        foreach ($data['auth_images'] ?? [] as $slot => $image) {
            if (! array_key_exists($slot, self::SLOTS)) {
                throw ValidationException::withMessages(['auth_images' => 'Choose an available authentication scenario.']);
            }
            if (empty($image['asset_id'])) {
                continue;
            }
            $asset = DB::table('editorial_assets')->find($image['asset_id']);
            if (! $asset || ! in_array($asset->content_type, ['image/jpeg', 'image/png', 'image/webp'], true) || ! Storage::disk('local')->exists($asset->path)) {
                throw ValidationException::withMessages(['auth_images.'.$slot.'.asset_id' => 'Upload an available editorial image before publishing.']);
            }
            if (trim($image['alt'] ?? '') === '') {
                throw ValidationException::withMessages(['auth_images.'.$slot.'.alt' => 'Describe this image before publishing.']);
            }
        }
    }

    /** @return array{images: stdClass} */
    public function published(): array
    {
        $content = app(PublicContent::class);
        $entry = $content->published('page')->where('published_slug', self::SLUG)->first();

        return $this->present($entry ? $content->decode($entry->published) : []);
    }

    /** @param array<string, mixed> $data @return array{images: stdClass} */
    public function present(array $data, bool $preview = false): array
    {
        $images = [];
        foreach (self::SLOTS as $slot => $label) {
            $image = $data['auth_images'][$slot] ?? [];
            if (empty($image['asset_id']) || trim($image['alt'] ?? '') === '') {
                continue;
            }
            $asset = DB::table('editorial_assets')->find($image['asset_id']);
            if ($asset && in_array($asset->content_type, ['image/jpeg', 'image/png', 'image/webp'], true) && Storage::disk('local')->exists($asset->path)) {
                $images[$slot] = ['url' => app(PublicContent::class)->assetUrl($asset->id, $preview), 'alt' => $image['alt']];
            }
        }

        return ['images' => (object) $images];
    }
}
