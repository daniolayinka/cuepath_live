<?php

namespace App;

use App\Models\GraphicItem;
use Illuminate\Support\Facades\Validator;

class SongImport
{
    public function rows(array $songs, int $workspaceId): array
    {
        $existing = GraphicItem::where('user_id', $workspaceId)->where('kind', 'song')->get();
        $fingerprints = [];
        $sources = [];
        $titles = [];
        foreach ($existing as $song) {
            $fingerprints[$this->fingerprint($song->title, $song->artist ?? '', $song->lyrics ?? '')] = $song->id;
            $titles[$this->canonical($song->title)] = $song->id;
            if (($song->import_source['provider'] ?? null) === 'cloudofworship') {
                $sources[$this->sourceKey($song->import_source)] = $song->id;
            }
        }
        $seen = [];
        $rows = [];
        foreach ($songs as $index => $song) {
            $validator = Validator::make($song, ['id' => ['required', 'string', 'max:200'], 'title' => ['required', 'string', 'max:160'], 'artist' => ['nullable', 'string', 'max:150'], 'lyrics' => ['required', 'string', 'max:120200'], 'churchId' => ['nullable', 'string', 'max:200']]);
            $errors = $validator->errors()->all();
            $sections = [];
            $status = 'invalid';
            $duplicateId = null;
            $valid = $validator->passes();
            if ($valid) {
                $song = $validator->validated();
                $sections = SongLyrics::sections($song['lyrics']);
                if (! count($sections) || count($sections) > 100) {
                    $errors[] = 'A song must produce between 1 and 100 lyric slides. Review its section breaks.';
                }
                if (array_filter($sections, fn (array $section) => mb_strlen($section['text']) > 1200)) {
                    $errors[] = 'A lyric line contains unbroken text longer than 1,200 characters. Add a word or line break before importing.';
                }
                if (! $errors) {
                    $fingerprint = $this->fingerprint($song['title'], $song['artist'] ?? '', $song['lyrics']);
                    $sourceKey = $this->sourceKey($song);
                    $title = $this->canonical($song['title']);
                    $duplicateId = $sources[$sourceKey] ?? $fingerprints[$fingerprint] ?? $titles[$title] ?? null;
                    $status = isset($sources[$sourceKey]) || isset($fingerprints[$fingerprint]) ? 'duplicate' : (isset($titles[$title]) ? 'conflict' : 'new');
                    if (isset($seen[$sourceKey]) || isset($seen[$fingerprint])) {
                        $status = 'duplicate_batch';
                    }
                    if ($status === 'new' && isset($seen['title|'.$title])) {
                        $status = 'conflict';
                    }
                    $seen['title|'.$title] = true;
                    $seen[$sourceKey] = true;
                    $seen[$fingerprint] = true;
                }
            }
            $rows[] = ['index' => $index, 'title' => is_string($song['title'] ?? null) ? $song['title'] : 'Untitled song', 'artist' => is_string($song['artist'] ?? null) ? $song['artist'] : '', 'lyrics' => is_string($song['lyrics'] ?? null) ? $song['lyrics'] : '', 'churchId' => is_string($song['churchId'] ?? null) ? $song['churchId'] : '', 'id' => is_string($song['id'] ?? null) ? $song['id'] : '', 'status' => $errors ? 'invalid' : $status, 'duplicate_id' => $duplicateId, 'errors' => $errors, 'sections' => $sections];
        }

        return $rows;
    }

    public function fingerprint(string $title, string $artist, string $lyrics): string
    {
        return hash('sha256', $this->canonical($title).'|'.$this->canonical($artist).'|'.trim(str_replace(["\r\n", "\r"], "\n", $lyrics)));
    }

    private function canonical(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(['’', '‘'], "'", $value))));
    }

    private function sourceKey(array $song): string
    {
        return hash('sha256', ($song['churchId'] ?? '').'|'.($song['id'] ?? ''));
    }
}
