<?php

namespace App\Http\Requests;

use App\SongLyrics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GraphicRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('kind') === 'song' && $this->exists('lyrics') && (is_string($this->input('lyrics')) || $this->input('lyrics') === null)) {
            $lyrics = str_replace(["\r\n", "\r"], "\n", $this->input('lyrics') ?? '');
            $this->merge(['lyrics' => $lyrics, 'sections' => SongLyrics::sections($lyrics, is_array($this->input('sections')) ? $this->input('sections') : [])]);
        }
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $layouts = match ($this->input('kind')) {
            'lower_third' => ['lower'], default => ['full', 'left', 'right', 'quarter']
        };

        return [
            'kind' => ['required', Rule::in(['lower_third', 'excerpt', 'song'])],
            'title' => ['required', 'string', 'max:160'],
            'config' => ['required', 'array:name,subtitle,body,reference,template,layout,background,foreground,accent,logo_id,font_size,bold,italic,text_align,transparent'],
            'config.transparent' => ['sometimes', 'boolean'], 'config.bold' => ['sometimes', 'boolean'], 'config.italic' => ['sometimes', 'boolean'], 'config.text_align' => ['sometimes', Rule::in(['left', 'center', 'right'])],
            'config.name' => ['nullable', 'string', 'max:90'], 'config.subtitle' => ['nullable', 'string', 'max:150'],
            'config.body' => ['nullable', 'string', 'max:1200'], 'config.reference' => ['nullable', 'string', 'max:150'],
            'config.template' => ['required', Rule::in(['logo', 'plain'])], 'config.layout' => ['required', Rule::in($layouts)],
            'config.background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'config.foreground' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'config.accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.logo_id' => ['nullable', 'integer', Rule::exists('logo_assets', 'id')->where('user_id', auth()->user()->workspaceId())], 'config.font_size' => ['required', 'integer', 'between:30,110'],
            'sections' => ['present', 'array', 'max:100'], 'sections.*' => ['array:id,label,text'],
            'sections.*.id' => ['sometimes', 'uuid', 'distinct'],
            'sections.*.label' => ['required', 'string', 'max:60'], 'sections.*.text' => ['nullable', 'string', 'max:1200'],
            'section_index' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'lyrics' => ['exclude_unless:kind,song', 'sometimes', 'nullable', 'string', 'max:120200'],
            'artist' => ['exclude_unless:kind,song', 'sometimes', 'nullable', 'string', 'max:150'],
            'people' => ['sometimes', 'array', $this->input('kind') === 'lower_third' ? 'max:100' : 'max:0'],
            'people.*' => ['array:id,name,subtitle'],
            'people.*.id' => ['sometimes', 'uuid', 'distinct'],
            'people.*.name' => ['required', 'string', 'max:90'],
            'people.*.subtitle' => ['nullable', 'string', 'max:150'],
            'person_index' => ['sometimes', 'integer', 'min:0', 'max:99'],
            'excerpts' => ['sometimes', 'array', $this->input('kind') === 'excerpt' ? 'max:100' : 'max:0'],
            'excerpts.*' => ['array:id,body,reference'],
            'excerpts.*.id' => ['sometimes', 'uuid', 'distinct'],
            'excerpts.*.body' => ['required', 'string', 'max:1200'],
            'excerpts.*.reference' => ['nullable', 'string', 'max:150'],
            'excerpt_index' => ['sometimes', 'integer', 'min:0', 'max:99'],
        ];
    }
}
