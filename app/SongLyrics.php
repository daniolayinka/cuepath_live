<?php

namespace App;

class SongLyrics
{
    public static function sections(string $lyrics, array $previous = []): array
    {
        $lyrics = str_replace(["\r\n", "\r"], "\n", $lyrics);
        $paragraphs = preg_split('/\n(?:[\t ]*\n)+/', trim($lyrics), -1, PREG_SPLIT_NO_EMPTY);

        $sections = [];
        foreach ($paragraphs as $index => $text) {
            $section = ['label' => 'Slide '.($index + 1), 'text' => trim($text)];
            foreach ($previous as $key => $old) {
                if (is_array($old) && ($old['text'] ?? null) === $section['text']) {
                    if (array_key_exists('id', $old)) {
                        $section['id'] = $old['id'];
                    }
                    unset($previous[$key]);
                    break;
                }
            }
            $sections[] = $section;
        }

        return $sections;
    }
}
