<?php

namespace App\Http\Requests;

use App\AuthPresentation;
use App\LandingContent;
use App\PublicContent;
use App\StaffAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SaveContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return StaffAccess::allows($this->user(), 'admin.content');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $entry = $this->route('entry') ? DB::table('content_entries')->find((int) $this->route('entry')) : null;
        $kind = $entry?->kind ?? $this->input('kind');
        $isLegalPage = PublicContent::isLegalPage($kind, $entry?->slug);
        $rules = [
            'kind' => ['required', Rule::in(['page', 'post', 'faq'])],
            'version' => [$entry ? 'required' : 'nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('content_entries', 'slug')->where('kind', $kind)->ignore($entry?->id)],
            'status' => ['prohibited'], 'published' => ['prohibited'], 'published_at' => ['prohibited'],
        ];
        if ($kind === 'faq') {
            return [...$rules, 'answer' => ['required', 'string', 'max:10000'], 'placements' => ['required', 'array', 'min:1', 'max:4'],
                'placements.*' => ['required', 'distinct', Rule::in(['home', 'features', 'pricing', 'blog'])], 'sort_order' => ['required', 'integer', 'between:0,100000']];
        }

        if ($kind === 'page' && $entry?->slug === AuthPresentation::SLUG) {
            return [...$rules, ...app(AuthPresentation::class)->rules(), 'slug' => ['required', Rule::in([AuthPresentation::SLUG])],
                'indexable' => ['required', 'boolean', 'declined'], 'follow_links' => ['required', 'boolean', 'declined']];
        }

        return [...$rules,
            'meta_title' => ['nullable', 'string', 'max:200'], 'meta_description' => ['nullable', 'string', 'max:1000'],
            'canonical_url' => ['nullable', 'url:http,https', 'max:500'], 'indexable' => ['required', 'boolean'], 'follow_links' => ['required', 'boolean'],
            'social_title' => ['nullable', 'string', 'max:200'], 'social_description' => ['nullable', 'string', 'max:1000'],
            'social_image_id' => ['nullable', 'uuid', 'exists:editorial_assets,id'], 'social_image_alt' => ['nullable', 'required_with:social_image_id', 'string', 'max:300'],
            ...($kind === 'post' || $isLegalPage ? [
                'excerpt' => [$isLegalPage ? 'nullable' : 'required', 'string', 'max:1000'], 'body' => ['required_unless:body_format,blocks', 'nullable', 'string', 'max:100000', 'not_regex:/!\[/'],
                'body_format' => ['nullable', Rule::in(['markdown', 'blocks'])],
                'body_blocks' => ['required_if:body_format,blocks', 'nullable', 'array', 'min:1', 'max:100'],
                'body_blocks.*' => ['array:id,type,html,embed_code,title,height,asset_id,alt,caption'],
                'body_blocks.*.id' => ['required', 'uuid', 'distinct'],
                'body_blocks.*.type' => ['required', Rule::in(['paragraph', 'heading', 'subheading', 'quote', 'bullets', 'numbered', 'image', 'embed'])],
                'body_blocks.*.html' => ['nullable', 'string', 'max:20000'],
                'body_blocks.*.embed_code' => ['nullable', 'string', 'max:10000'],
                'body_blocks.*.title' => ['nullable', 'string', 'max:300'],
                'body_blocks.*.height' => ['nullable', 'integer', 'between:200,2000'],
                'body_blocks.*.asset_id' => ['nullable', 'uuid', 'exists:editorial_assets,id'],
                'body_blocks.*.alt' => ['nullable', 'string', 'max:300'],
                'body_blocks.*.caption' => ['nullable', 'string', 'max:500'],
                'author' => [$isLegalPage ? 'nullable' : 'required', 'string', 'max:120'],
                'cover_image_id' => ['nullable', 'uuid', 'exists:editorial_assets,id'], 'cover_image_alt' => ['nullable', 'required_with:cover_image_id', 'string', 'max:300'],
            ] : [
                ...($entry?->slug === 'home' ? app(LandingContent::class)->rules() : []),
                'hero_title' => ['required', 'string', 'max:200'], 'hero_description' => ['required', 'string', 'max:1000'],
            ]),
        ];
    }
}
