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
    public const VERSIONS = [
        'KJV' => 'eng_kjv',
        'BSB' => 'BSB',
        'WEB' => 'eng_webpb',
        'ASV' => 'eng_asv',
        'BBE' => 'eng_bbe',
    ];

    private function get(string $path): array
    {
        $base = rtrim(config('services.bible.base_url'), '/');
        if ($base !== 'https://bible.helloao.org/api') {
            throw new HttpException(503, 'The Bible API URL must be https://bible.helloao.org/api.');
        }

        return Cache::remember('bible:ao:v1:'.hash('sha256', $path), now()->addMonths(6), function () use ($base, $path) {
            try {
                $response = Http::acceptJson()->connectTimeout(4)->timeout(20)->withoutRedirecting()->get($base.'/'.$path);
            } catch (ConnectionException) {
                throw new HttpException(503, 'The Bible service could not be reached. Try again shortly.');
            }
            if (! $response->successful() || ! is_array($response->json())) {
                throw new HttpException(503, 'The Bible service could not load this passage. Try again shortly.');
            }

            return $response->json();
        });
    }

    private function licensed(array $translation): bool
    {
        return ($translation['license']['publicDomain'] ?? false) === true
            && ($translation['license']['commercialUse'] ?? null) === 'allowed';
    }

    public function translations(): array
    {
        $available = $this->get('available_translations.json')['translations'] ?? [];
        $result = [];
        foreach (self::VERSIONS as $code => $id) {
            $bible = collect($available)->firstWhere('id', $id);
            if ($bible && $this->licensed($bible)) {
                $result[] = ['code' => $code, 'name' => $bible['name']];
            }
        }

        return $result;
    }

    private function id(string $translation): string
    {
        if (! isset(self::VERSIONS[$translation])) {
            throw ValidationException::withMessages(['translation' => 'Choose an available Bible translation.']);
        }

        return self::VERSIONS[$translation];
    }

    private function assertTranslation(array $data, string $translation): array
    {
        $bible = $data['translation'] ?? [];
        if (($bible['id'] ?? null) !== $this->id($translation) || ! $this->licensed($bible) || empty($bible['name'])) {
            throw new HttpException(503, 'This translation is not available for commercial display.');
        }

        return $bible;
    }

    public function books(string $translation): array
    {
        $data = $this->get($this->id($translation).'/books.json');
        $this->assertTranslation($data, $translation);

        return array_map(fn ($book) => ['id' => $book['id'], 'name' => $book['name'], 'chapters' => array_map(fn ($number) => ['id' => $book['id'].'.'.$number, 'number' => $number], range(1, $book['numberOfChapters']))], array_values(array_filter($data['books'] ?? [], fn ($book) => is_string($book['id'] ?? null) && preg_match('/^[A-Z0-9]{3}$/', $book['id']) && is_string($book['name'] ?? null) && ($book['numberOfChapters'] ?? 0) > 0 && $book['numberOfChapters'] <= 150)));
    }

    public function chapter(string $translation, string $book, string $chapter): array
    {
        $bookData = collect($this->books($translation))->firstWhere('id', $book);
        if (! $bookData || ! collect($bookData['chapters'])->contains('id', $chapter)) {
            throw ValidationException::withMessages(['chapter' => 'Choose a valid book and chapter.']);
        }
        $number = (int) substr($chapter, strlen($book) + 1);
        $data = $this->get($this->id($translation).'/'.$book.'/'.$number.'.simple.json');
        $bible = $this->assertTranslation($data, $translation);
        if (($data['book']['id'] ?? null) !== $book || ($data['chapter']['number'] ?? null) !== $number) {
            throw new HttpException(503, 'The Bible service returned a different chapter. Try again shortly.');
        }
        $verses = [];
        foreach ($data['chapter']['content'] ?? [] as $verse) {
            if (($verse['type'] ?? null) === 'verse' && is_int($verse['number'] ?? null) && $verse['number'] > 0 && is_string($verse['text'] ?? null) && trim($verse['text']) !== '') {
                $verses[] = ['number' => $verse['number'], 'text' => $verse['text']];
            }
        }
        if (! $verses) {
            throw new HttpException(503, 'No verses were returned for this chapter.');
        }

        return ['reference' => $bookData['name'].' '.$number, 'verses' => $verses, 'copyright' => $bible['name'].' · Public domain · Source: AO Lab Free Use Bible API', 'provider' => 'ao-lab'];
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
        $logo = LogoAsset::workspaceSelection(auth()->user());
        $config['logo_id'] = $logo?->id;
        $logoUrl = $logo?->url;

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

            return ['kind' => 'bible', ...$config, 'logo_url' => $logoUrl, 'body' => implode("\n", array_map(fn ($v) => $v['number'].' '.$v['text'], $page)), 'reference' => $reference, 'copyright' => $chapter['copyright'], 'provider' => 'ao-lab'];
        }, $pages);
    }
}
