<?php

namespace App;

use DOMXPath;

class WordNoteStyles
{
    public static function markedNote(string $paragraph): ?string
    {
        $note = preg_replace('/^\s*Presenter\h+Notes\h*:\s*/iu', '', $paragraph, 1, $matches);

        return $matches ? $note : null;
    }

    /** @return array<string, bool> */
    public static function fromStyles(?DOMXPath $styles): array
    {
        $notes = ['PresenterNotes' => true];
        $parents = [];
        foreach ($styles?->query('//w:style') ?? [] as $style) {
            $id = $styles->evaluate('string(@w:styleId)', $style);
            $name = $styles->evaluate('string(w:name/@w:val)', $style);
            if (strcasecmp($name, 'Presenter Notes') === 0) {
                $notes[$id] = true;
            }
            $parents[$id] = $styles->evaluate('string(w:basedOn/@w:val)', $style);
        }
        foreach ($parents as $id => $parent) {
            $seen = [];
            while ($parent !== '' && ! isset($seen[$parent])) {
                if (isset($notes[$parent])) {
                    $notes[$id] = true;
                    break;
                }
                $seen[$parent] = true;
                $parent = $parents[$parent] ?? '';
            }
        }

        return $notes;
    }
}
