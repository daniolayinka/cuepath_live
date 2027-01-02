<?php

namespace App;

use App\Models\MediaAsset;
use App\Models\StudioState;
use App\Models\User;
use Illuminate\Support\Str;

class WordPresentation
{
    public function branding(User $user): array
    {
        $branding = StudioState::where('user_id', $user->workspaceId())->value('branding') ?? StudioState::defaultBranding();

        return ['primary' => $branding['background'], 'accent' => $branding['accent'], 'account_name' => $branding['name']];
    }

    /** @param list<array> $blocks */
    public function compose(array $blocks, array $design, string $fallbackTitle, array &$notes = []): array
    {
        $title = $fallbackTitle;
        $slides = [];
        $current = null;
        $numbering = [];
        $foundTitle = false;
        $section = (string) Str::uuid();
        $notes = [];
        $flush = function () use (&$slides, &$current, &$section): void {
            if ($current && ($current['title'] !== '' || count($current['blocks']))) {
                $current['layout'] = $this->layout($current);
                $current['section_id'] = $section;
                $slides[] = $current;
            }
            $current = null;
        };
        foreach ($blocks as $block) {
            if ($block['type'] === 'presenter_note') {
                $notes[$section] = isset($notes[$section]) ? $notes[$section]."\n\n".$block['text'] : $block['text'];

                continue;
            }
            if ($block['type'] === 'break') {
                $flush();

                continue;
            }
            if ($block['type'] === 'text' && ($block['list'] ?? null)) {
                $list = $block['list'];
                $key = $list['id'].':'.$list['level'];
                $numbering[$key] = isset($numbering[$key]) ? $numbering[$key] + 1 : $list['start'];
                foreach (array_keys($numbering) as $other) {
                    if (str_starts_with($other, $list['id'].':') && (int) explode(':', $other)[1] > $list['level']) {
                        unset($numbering[$other]);
                    }
                }
                $block['list']['label'] = $list['format'] === 'bullet' ? '•' : preg_replace_callback('/%([1-9])/', function (array $match) use ($numbering, $list): string {
                    $value = $numbering[$list['id'].':'.((int) $match[1] - 1)] ?? 1;

                    return $this->number($value, $list['format']);
                }, $list['pattern']);
            }
            $headingTitle = $block['type'] === 'text' ? trim(($block['list']['label'] ?? '').' '.implode('', array_column($block['runs'], 'text'))) : '';
            if ($block['type'] === 'text' && ($block['heading'] ?? null) === 1 && ! $foundTitle) {
                $flush();
                $section = (string) Str::uuid();
                $title = $headingTitle;
                $foundTitle = true;
                $current = $this->slide($title, true);

                continue;
            }
            if ($block['type'] === 'text' && ($block['heading'] ?? null) === 2) {
                $flush();
                $section = (string) Str::uuid();
                $current = $this->slide($headingTitle);

                continue;
            }
            $current ??= $this->slide('');
            if ($block['type'] === 'text' && ($block['role'] ?? null) === 'caption' && ($current['blocks'][array_key_last($current['blocks'])]['type'] ?? null) === 'image') {
                $current['blocks'][array_key_last($current['blocks'])]['caption'] = $block['runs'];

                continue;
            }
            if ($block['type'] === 'text' && ($current['blocks'][array_key_last($current['blocks'])]['type'] ?? null) === 'image') {
                $flush();
                $current = $this->slide('');
            }
            if ($block['type'] === 'image' && collect($current['blocks'])->contains('type', 'image')) {
                $flush();
                $current = $this->slide('');
            }
            $current['blocks'][] = $block;
        }
        $flush();
        abort_unless(count($slides), 422, 'The document contains no presentation content.');

        abort_if(array_diff(array_keys($notes), array_column($slides, 'section_id')), 422, 'Place presenter notes after the heading or content of the slide they belong to.');
        unset($design['logo_id'], $design['logo_url']);

        return [...$design, 'title' => $title, 'slides' => $slides, 'pages' => count($slides)];
    }

    private function slide(string $title, bool $cover = false): array
    {
        return ['id' => (string) Str::uuid(), 'title' => $title, 'layout' => $cover ? 'cover' : 'content', 'cover_style' => 'split', 'blocks' => []];
    }

    private function layout(array $slide): string
    {
        $image = collect($slide['blocks'])->contains('type', 'image');
        if ($slide['layout'] === 'cover') {
            return $image ? 'cover-image' : 'cover';
        }
        if ($image) {
            return 'image';
        }
        $lists = collect($slide['blocks'])->filter(fn (array $block): bool => ! empty($block['list']))->count();

        return $lists ? ($lists === count($slide['blocks']) ? 'lists' : 'content-list') : 'content';
    }

    private function number(int $value, string $format): string
    {
        if (in_array($format, ['lowerLetter', 'upperLetter'], true)) {
            $letters = '';
            while ($value > 0) {
                $value--;
                $letters = chr(65 + $value % 26).$letters;
                $value = intdiv($value, 26);
            }

            return $format === 'lowerLetter' ? strtolower($letters) : $letters;
        }
        if (in_array($format, ['lowerRoman', 'upperRoman'], true)) {
            $roman = '';
            foreach ([1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD', 100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL', 10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I'] as $number => $symbol) {
                while ($value >= $number) {
                    $roman .= $symbol;
                    $value -= $number;
                }
            }

            return $format === 'lowerRoman' ? strtolower($roman) : $roman;
        }

        return (string) $value;
    }

    public function payload(MediaAsset $asset, ?string $token = null): array
    {
        $metadata = $asset->metadata;
        unset($metadata['logo_id'], $metadata['logo_url']);
        foreach ($metadata['assets'] ?? [] as $ref => $image) {
            $metadata['assets'][$ref]['url'] = $token
                ? route('output.word-image', ['token' => $token, 'mediaAsset' => $asset->id, 'ref' => $ref])
                : route('studio.word-image', ['mediaAsset' => $asset->id, 'ref' => $ref]);
        }

        return $metadata;
    }
}
