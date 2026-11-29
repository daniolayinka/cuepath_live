<?php

namespace App;

use App\Models\LogoAsset;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BibleApi
{
    private const VERSIONS = ['NIV' => '78a9f6124f344018-01', 'NKJV' => '63097d2a0a2f7db3-01', 'NLT' => 'd6e14a625393b4da-01'];

    private function get(string $path, array $query = []): array
    {
        $key = config('services.bible.key');
        $base = rtrim(config('services.bible.base_url'), '/');
        if (! $key) {
            throw new HttpException(503, 'Bible access has not been configured.');
        }
        if ($base !== 'https://rest.api.bible') {
            throw new HttpException(503, 'The Bible API URL must be https://rest.api.bible.');
        }
        $cacheKey = 'bible:'.hash('sha256', $key).':'.hash('sha256', $path.json_encode($query));

        return Cache::remember($cacheKey, now()->addHours(12), function () use ($base, $key, $path, $query) {
            try {
                $response = Http::withHeaders(['api-key' => $key])->acceptJson()->connectTimeout(4)->timeout(15)->withoutRedirecting()->get($base.'/v1/'.$path, $query);
            } catch (ConnectionException) {
                throw new HttpException(503, 'The Bible service could not be reached. Try again shortly.');
            }
            if (! $response->successful() || ! is_array($response->json('data'))) {
                throw new HttpException(503, 'The Bible service could not load this passage. Check translation access and try again.');
            }

            return $response->json();
        });
    }

    public function translations(): array
    {
        $available = $this->get('bibles', ['language' => 'eng'])['data'];
        $result = [];
        foreach (self::VERSIONS as $code => $id) {
            $bible = collect($available)->firstWhere('id', $id);
            if ($bible) {
                $result[] = ['code' => $code, 'name' => $bible['name']];
            }
        }

        return $result;
    }

    private function id(string $translation): string
    {
        if (! isset(self::VERSIONS[$translation])) {
            throw ValidationException::withMessages(['translation' => 'Choose NIV, NKJV or NLT.']);
        }

        return self::VERSIONS[$translation];
    }

    public function books(string $translation): array
    {
        return array_map(fn ($book) => ['id' => $book['id'], 'name' => $book['name'], 'chapters' => array_values(array_map(fn ($chapter) => ['id' => $chapter['id'], 'number' => (int) $chapter['number']], array_filter($book['chapters'] ?? [], fn ($chapter) => ctype_digit((string) $chapter['number']) && (int) $chapter['number'] > 0)))], $this->get('bibles/'.$this->id($translation).'/books', ['include-chapters' => 'true'])['data']);
    }

    public function chapter(string $translation, string $book, string $chapter): array
    {
        $bookData = collect($this->books($translation))->firstWhere('id', $book);
        if (! $bookData || ! collect($bookData['chapters'])->contains('id', $chapter)) {
            throw ValidationException::withMessages(['chapter' => 'Choose a valid book and chapter.']);
        }
        $response = $this->get('bibles/'.$this->id($translation).'/chapters/'.$chapter, ['content-type' => 'json', 'include-notes' => 'false', 'include-titles' => 'false', 'include-chapter-numbers' => 'false', 'include-verse-numbers' => 'false', 'include-verse-spans' => 'true']);
        $data = $response['data'];
        if (! is_array($data['content'] ?? null)) {
            throw new HttpException(503, 'The Bible service returned an unsupported chapter format.');
        }
        $verses = [];
        $walk = function (array $nodes, ?string $verseId = null) use (&$walk, &$verses, $chapter) {
            foreach ($nodes as $node) {
                if (in_array($node['name'] ?? '', ['note', 'verse', 'chapter'], true)) {
                    continue;
                }
                $id = $node['attrs']['verseId'] ?? $verseId;
                if (($node['type'] ?? '') === 'text' && $id && preg_match('/^'.preg_quote($chapter, '/').'\.(\d+)$/', $id, $match)) {
                    $number = (int) $match[1];
                    $verses[$number] = ($verses[$number] ?? '').($node['text'] ?? '');
                }
                if (isset($node['items'])) {
                    $walk($node['items'], $id);
                    if (($node['name'] ?? '') === 'para' && $verses) {
                        $verses[array_key_last($verses)] .= ' ';
                    }
                }
            }
        };
        $walk($data['content']);
        ksort($verses);
        $result = [];
        foreach ($verses as $number => $text) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($text !== '') {
                $result[] = ['number' => $number, 'text' => $text];
            }
        }
        if (! $result) {
            throw new HttpException(503, 'No verses were returned for this chapter.');
        }

        $copyright = trim(html_entity_decode(strip_tags($data['copyright'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $viewToken = $response['meta']['fumsToken'] ?? null;
        if ($copyright === '' || ! is_string($viewToken) || $viewToken === '') {
            throw new HttpException(503, 'The Bible service did not provide the required translation attribution. Try again shortly.');
        }

        return ['reference' => $data['reference'], 'verses' => $result, 'copyright' => $copyright, 'fums_token' => $viewToken];
    }

    public function slides(array $selection): array
    {
        $chapter = $this->chapter($selection['translation'], $selection['book'], $selection['chapter']);
        $numbers = $selection['verses'];
        sort($numbers, SORT_NUMERIC);
        $available = collect($chapter['verses'])->keyBy('number');
        $config = $selection['config'];
        $budget = (int) ((match ($config['layout']) {
            'quarter' => 190, 'left', 'right' => 350, default => 700
        }) * min(1.5, 86 / $config['font_size']));
        $pages = [];
        $page = [];
        $length = 0;
        foreach ($numbers as $number) {
            if (! isset($available[$number])) {
                throw ValidationException::withMessages(['verses' => 'One of the selected verses is not available in this chapter.']);
            }
            $verse = $available[$number];
            $size = mb_strlen($verse['text']) + 5;
            if ($page && $length + $size > $budget) {
                $pages[] = $page;
                $page = [];
                $length = 0;
            }
            $page[] = $verse;
            $length += $size;
        }
        if ($page) {
            $pages[] = $page;
        }
        $logoUrl = empty($config['logo_id']) ? null : LogoAsset::findOrFail($config['logo_id'])->url;

        return array_map(function ($page) use ($config, $chapter, $selection, $logoUrl) {
            $ranges = [];
            foreach (array_column($page, 'number') as $number) {
                $last = count($ranges) - 1;
                if ($last >= 0 && $ranges[$last][1] + 1 === $number) {
                    $ranges[$last][1] = $number;
                } else {
                    $ranges[] = [$number, $number];
                }
            }
            $reference = $chapter['reference'].':'.implode(', ', array_map(fn ($r) => $r[0] === $r[1] ? $r[0] : $r[0].'–'.$r[1], $ranges)).' · '.$selection['translation'];

            return ['kind' => 'bible', ...$config, 'logo_url' => $logoUrl, 'body' => implode("\n", array_map(fn ($v) => $v['number'].' '.$v['text'], $page)), 'reference' => $reference, 'copyright' => $chapter['copyright'], 'fums_token' => $chapter['fums_token']];
        }, $pages);
    }
}
