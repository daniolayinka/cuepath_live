<?php

namespace App;

class SongLyrics
{
    public static function sections(string $lyrics, array $previous = []): array
    {
        $lyrics = str_replace(["\r\n", "\r"], "\n", $lyrics);
        $lyrics = preg_replace('/\[force-verse-break\]/i', "\n\n", $lyrics);
        $sections = [];
        $lines = [];
        $label = null;
        $flush = function () use (&$sections, &$lines, &$label, &$previous): void {
            $text = trim(implode("\n", $lines));
            $lines = [];
            if ($text === '') {
                return;
            }
            $part = 0;
            while ($text !== '') {
                $length = mb_strlen($text);
                $end = min(1200, $length);
                if ($length > 1200) {
                    $head = mb_substr($text, 0, 1201);
                    $break = mb_strrpos($head, "\n");
                    if ($break === false || $break < 300) {
                        $break = mb_strrpos($head, ' ');
                    }
                    if ($break !== false && $break > 0) {
                        $end = $break;
                    } else {
                        $end = $length;
                    }
                }
                $body = trim(mb_substr($text, 0, $end));
                $text = ltrim(mb_substr($text, $end));
                $part++;
                $section = ['label' => $label ? $label.($part > 1 ? ' ('.$part.')' : '') : 'Slide '.(count($sections) + 1), 'text' => $body];
                foreach ($previous as $key => $old) {
                    if (is_array($old) && ($old['text'] ?? null) === $body) {
                        if (isset($old['id'])) {
                            $section['id'] = $old['id'];
                        }
                        unset($previous[$key]);
                        break;
                    }
                }
                $sections[] = $section;
            }
            $label = null;
        };
        foreach (explode("\n", $lyrics) as $line) {
            if (preg_match('/^\s*\[?(Verse(?:\s+\d+)?|Chorus(?:\s+\d+)?|Pre[- ]chorus(?:\s+\d+)?|Bridge(?:\s+\d+)?|Refrain|Intro|Outro|Tag|Ending)\]?:?\s*$/i', $line, $match)) {
                $flush();
                $label = trim($match[1]);
            } elseif (trim($line) === '') {
                $flush();
            } else {
                $lines[] = $line;
            }
        }
        $flush();

        return $sections;
    }
}
