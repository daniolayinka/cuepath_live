<?php

namespace App\Http\Requests;

use App\BibleApi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BibleSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'translation' => ['required', Rule::in(BibleApi::codes())],
            'second_translation' => ['nullable', 'different:translation', Rule::in(BibleApi::codes())],
            'book' => ['required', 'regex:/^[A-Z0-9]{3}$/'],
            'chapter' => ['required', 'regex:/^[A-Z0-9]{3}\.\d{1,3}$/'],
            'verses' => ['required', 'array', 'min:1', 'max:200'],
            'verses.*' => ['required', 'integer', 'between:1,200', 'distinct'],
            'slide_index' => ['sometimes', 'integer', 'between:0,199'],
            'body' => ['prohibited'], 'reference' => ['prohibited'], 'text' => ['prohibited'],
            'config' => ['required', 'array:layout,background,foreground,accent,logo_id,font_size,bold,italic,text_align,transparent'],
            'config.layout' => ['required', Rule::in(['full', 'left', 'right', 'quarter'])],
            'config.background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.foreground' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'config.logo_id' => ['nullable', 'integer', Rule::exists('logo_assets', 'id')->where('user_id', auth()->user()->workspaceId())],
            'config.transparent' => ['sometimes', 'boolean'], 'config.bold' => ['sometimes', 'boolean'], 'config.italic' => ['sometimes', 'boolean'], 'config.text_align' => ['sometimes', Rule::in(['left', 'center', 'right'])],
            'config.font_size' => ['required', 'integer', 'between:30,110'],
        ];
    }
}
