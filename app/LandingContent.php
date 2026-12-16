<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LandingContent
{
    public function sections(): array
    {
        return json_decode(file_get_contents(resource_path('content/landing-sections.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function imageKeys(): array
    {
        return array_column(array_merge(...array_column($this->sections(), 'images')), 'key');
    }

    public function rules(): array
    {
        $copy = array_column(array_merge(...array_column($this->sections(), 'copy')), 'key');
        $rules = ['landing_copy' => ['sometimes', 'array:'.implode(',', $copy)],
            'landing_images' => ['sometimes', 'array:'.implode(',', $this->imageKeys())]];
        foreach ($copy as $key) {
            $rules['landing_copy.'.$key] = ['sometimes', 'required', 'string', 'max:2000'];
        }
        foreach ($this->imageKeys() as $key) {
            $rules['landing_images.'.$key] = ['sometimes', 'array:asset_id,alt'];
            $rules['landing_images.'.$key.'.asset_id'] = ['nullable', 'uuid', 'exists:editorial_assets,id'];
            $rules['landing_images.'.$key.'.alt'] = ['required_with:landing_images.'.$key.'.asset_id', 'nullable', 'string', 'max:300'];
        }

        return $rules;
    }

    public function defaults(array $data): array
    {
        if (($data['slug'] ?? '') !== 'home') {
            return $data;
        }
        if (! isset($data['landing_copy'])) {
            if (($data['hero_title'] ?? '') === "From cue to screen.\nStay in control.") {
                $data['hero_title'] = "Run your live\npresentations\nwith confidence.";
            }
            if (str_starts_with($data['hero_description'] ?? '', 'Prepare songs, slides and media.')) {
                $data['hero_description'] = 'Scripture, lyrics, slides and speaker graphics. Prepare the next cue while the current moment stays on screen.';
            }
        }
        foreach ($this->sections() as $section) {
            foreach ($section['copy'] as $field) {
                $data['landing_copy'][$field['key']] ??= $field['default'];
            }
            foreach ($section['images'] as $field) {
                $data['landing_images'][$field['key']] ??= ['asset_id' => null, 'alt' => $field['alt']];
            }
        }

        return $data;
    }

    public function validateImages(array $data): void
    {
        foreach ($data['landing_images'] ?? [] as $key => $image) {
            if (empty($image['asset_id'])) {
                continue;
            }
            $asset = DB::table('editorial_assets')->find($image['asset_id']);
            if (! $asset || ! Storage::disk('local')->exists($asset->path)) {
                throw ValidationException::withMessages(['landing_images.'.$key.'.asset_id' => 'Upload an available image before publishing.']);
            }
        }
    }

    public function present(array $data, bool $preview): array
    {
        $data = $this->defaults($data);
        foreach ($data['landing_images'] ?? [] as $key => $image) {
            $data['landing_images'][$key]['url'] = empty($image['asset_id']) ? null : app(PublicContent::class)->assetUrl($image['asset_id'], $preview);
        }

        return $data;
    }
}
