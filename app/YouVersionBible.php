<?php

namespace App;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

class YouVersionBible
{
    public static function editions(): array
    {
        if (! config('services.bible.youversion_key')) {
            return [];
        }

        $catalogue = config('bible_editions', []);

        return app()->isLocal() ? $catalogue : array_intersect_key(
            $catalogue,
            array_flip(config('services.bible.youversion_editions', []))
        );
    }

    private function get(string $code, string $suffix = '', array $query = []): array
    {
        abort_unless(isset(self::editions()[$code]), 422, 'Unknown Bible edition.');
        $id = substr($code, 3);
        try {
            $response = Http::acceptJson()->withHeaders(['X-YVP-App-Key' => config('services.bible.youversion_key')])
                ->withoutRedirecting()->connectTimeout(4)->timeout(16)
                ->get("https://api.youversion.com/v1/bibles/{$id}{$suffix}", $query);
        } catch (ConnectionException) {
            throw new HttpException(503, 'The edition could not be reached. Retry this passage.');
        }
        abort_unless($response->successful() && is_array($response->json()), 503, 'The edition could not return this passage.');

        return $response->json();
    }

    public function books(string $code): array
    {
        $books = [];
        foreach ($this->get($code, '/books', ['page_size' => 99])['data'] ?? [] as $book) {
            $chapters = [];
            foreach ($book['chapters'] ?? [] as $chapter) {
                if (ctype_digit((string) $chapter['id']) && $chapter['passage_id'] === $book['id'].'.'.$chapter['id']) {
                    $chapters[] = ['id' => $chapter['passage_id'], 'number' => (int) $chapter['id']];
                }
            }
            if ($chapters) {
                $books[] = ['id' => $book['id'], 'name' => $book['title'], 'chapters' => $chapters];
            }
        }
        abort_unless($books, 503, 'The book list could not be loaded.');

        return $books;
    }

    public function chapter(string $code, string $book, string $chapter): array
    {
        abort_unless(str_starts_with($chapter, $book.'.'), 422, 'Book and chapter must match.');
        $meta = $this->get($code);
        abort_unless(($meta['id'] ?? null) === (int) substr($code, 3) && in_array($book, $meta['books'] ?? [], true), 422, 'This edition does not contain that book.');
        $data = $this->get($code, '/passages/'.$chapter, ['format' => 'html', 'include_notes' => 'true']);
        abort_unless(($data['id'] ?? '') === $chapter && ! empty($data['content']), 503, 'The edition returned a different passage.');
        $verses = self::parseVerses($data['content']);
        abort_unless($verses && ! empty($meta['copyright']), 503, 'The verses or attribution could not be loaded.');

        return ['reference' => $data['reference'] ?? str_replace('.', ' ', $chapter), 'edition' => $meta['localized_abbreviation'] ?: $meta['abbreviation'], 'verses' => $verses, 'copyright' => strip_tags($meta['copyright']).' · YouVersion', 'biblica_attribution' => ($meta['organization_id'] ?? null) === '05a9aa40-37b6-4e34-b9f1-a443fa4b1fff' || strcasecmp(trim($meta['publisher_name'] ?? ''), 'Biblica') === 0, 'provider' => 'youversion'];
    }

    public static function parseVerses(string $html): array
    {
        $doc = new DOMDocument;
        $doc->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $verses = [];
        $number = null;
        $visit = function (DOMNode $node) use (&$visit, &$verses, &$number) {
            if ($node instanceof DOMText && $number !== null) {
                $verses[$number]['text'] .= $node->textContent;
            }
            if ($node instanceof DOMElement) {
                $classes = explode(' ', $node->getAttribute('class'));
                if (in_array('yv-v', $classes, true)) {
                    $id = $node->getAttribute('v');
                    $number = ctype_digit($id) ? (int) $id : null;
                    if ($number !== null) {
                        $verses[$number] ??= ['number' => $number, 'text' => '', 'notes' => []];
                        $end = $node->getAttribute('ev');
                        if (ctype_digit($end) && (int) $end > $number) {
                            $verses[$number]['end'] = (int) $end;
                        }
                    }

                    return;
                }
                if (in_array('yv-n', $classes, true)) {
                    if ($number !== null) {
                        $verses[$number]['notes'][] = trim($node->textContent);
                    }

                    return;
                }
                if (in_array('yv-vlbl', $classes, true) || array_filter($classes, fn ($c) => preg_match('/^(s[0-9]*|ms[0-9]*|mr|r|d|mt[0-9]*)$/', $c))) {
                    return;
                }
                if ($number !== null && in_array($node->tagName, ['br', 'div', 'p'], true)) {
                    $verses[$number]['text'] .= ' ';
                }
            }
            foreach ($node->childNodes as $child) {
                $visit($child);
            }
        };
        $visit($doc);
        foreach ($verses as &$verse) {
            $verse['text'] = trim(preg_replace('/\s+/u', ' ', $verse['text']));
        }

        return array_values(array_filter($verses, fn ($v) => $v['text'] !== ''));
    }
}
