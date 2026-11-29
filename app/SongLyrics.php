<?php

namespace App;

class SongLyrics
{
    public static function sections(string $lyrics): array
    {
        $lyrics = str_replace(["\r\n", "\r"], "\n", $lyrics);
        $paragraphs = preg_split('/\n(?:[\t ]*\n)+/', trim($lyrics), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_map(fn (string $text, int $index): array => ['label' => 'Slide '.($index + 1), 'text' => trim($text)], $paragraphs, array_keys($paragraphs)));
    }
}
