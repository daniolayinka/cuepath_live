<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LandingContent
{
    public const HERO_TITLE = 'Your live production studio, right in your browser.';

    public const HERO_DESCRIPTION = 'Switch the camera. Mix the sound. Cue what’s next.';

    public const HOME_META_DESCRIPTION = 'Switch cameras, mix audio and bring graphics, captions and media on screen as the event unfolds. Show your live output on a projector or bring it into OBS and other compatible production tools through a single URL.';

    private const PREVIOUS_HOME_COPY = [
        'companion_1' => 'The phone companion',
        'companion_6' => 'Open the companion',
        'companion_7' => 'Companion access depends on your plan.',
        'paid_feature_companion' => 'Phone companion — Control slides from your phone, whether you’re in the room or across the ocean.',
        'camera_body' => 'With optional Studio Live, preview a remote camera or capture-card feed before switching to it. Use Studio’s audio controls to balance your microphone or sound card with a video clip. Listen checks the sound locally. A separate control sends your main audio to OBS.',
        'companion_3' => 'See which slide your audience is watching and what comes next. Move forward or back from your phone as you present.',
        'companion_4' => 'Find saved content in your library',
        'companion_5' => 'Shared libraries. Separate member outputs.',
        'outputs_1' => 'Audience composition · Sunday Worship Service',
        'demo_caption_1' => 'Find a passage in your chosen translation. Keep the current verse on screen while you preview the next one.',
        'demo_caption_2' => 'Select the next verse or chorus while the congregation sings the line already on screen.',
        'demo_caption_3' => 'Prepare a name tag, introduce a topic with a lower third or bring up a quotation. Use a ticker for notices that need to stay visible across cues.',
        'demo_caption_4' => 'Cue a video from the moment you want, place a photograph behind text or arrange images into a timed slideshow.',
        'demo_caption_5' => 'Preview a PDF or PowerPoint page, or turn a Word document into styled slides and choose where to begin.',
        'demo_caption_6' => 'Review a passage of transcribed speech, edit the wording and send it on screen as a caption.',
    ];

    private const PREVIOUS_HOME_ALT_TEXT = [
        'output_venue_image' => 'The interview projected above a seated audience',
        'camera_setup' => 'Saved local and remote sources beside local camera setup and its disconnected status',
        'outputs_image_1' => 'Service title and venue over a worship photograph in the prepared audience composition',
        'demo_screen_1' => 'James 3:3 in the left half of Preview over a service photograph, with James 3:1 still Live',
        'demo_screen_2' => 'Song lyrics in the lower quarter over a photograph of a woman singing.',
        'demo_screen_3' => 'Sunday Worship Service lower third over a man holding a microphone at New Tribes Assembly.',
        'demo_screen_4' => 'Service photographs in the slideshow editor, with the third photograph selected in Preview',
        'demo_screen_5' => 'Docx to Slide selected in Files, with a 35-slide presentation and its title slide in Preview',
        'demo_screen_6' => 'A saved Meeting transcript in the lower quarter over a black-and-white worship photograph.',
    ];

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
        if (in_array($data['hero_title'] ?? '', ["From cue to screen.\nStay in control.", "Run your live\npresentations\nwith confidence."], true)) {
            $data['hero_title'] = self::HERO_TITLE;
        }
        if (in_array($data['hero_description'] ?? '', [
            'Prepare songs, slides and media. Preview every moment, then send it live—from your computer or phone.',
            self::HOME_META_DESCRIPTION,
            'Scripture, lyrics, slides and speaker graphics. Prepare the next cue while the current moment stays on screen.',
        ], true)) {
            $data['hero_description'] = self::HERO_DESCRIPTION;
        }
        foreach ($this->sections() as $section) {
            foreach ($section['copy'] as $field) {
                $key = $field['key'];
                $saved = $data['landing_copy'][$key] ?? null;
                if ($key === 'camera_body' && $saved === str_replace('With optional Studio Live', 'With Studio Live', self::PREVIOUS_HOME_COPY['camera_body'])) {
                    $saved = null;
                }
                if ($saved === null || (isset(self::PREVIOUS_HOME_COPY[$key]) && $saved === self::PREVIOUS_HOME_COPY[$key])) {
                    $data['landing_copy'][$key] = $field['default'];
                }
            }
            foreach ($section['images'] as $field) {
                $key = $field['key'];
                $data['landing_images'][$key] ??= ['asset_id' => null, 'alt' => $field['alt']];
                $image = $data['landing_images'][$key];
                if (isset(self::PREVIOUS_HOME_ALT_TEXT[$key]) && empty($image['asset_id']) && ($image['alt'] ?? null) === self::PREVIOUS_HOME_ALT_TEXT[$key]) {
                    $data['landing_images'][$key]['alt'] = $field['alt'];
                }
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
