<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class TickerGroup extends Model
{
    use HasFactory, HasUuids;

    protected $attributes = ['revision' => 1];

    protected $fillable = ['user_id', 'name', 'messages', 'config', 'revision'];

    public function playbackSnapshot(float $textWidth, ?string $messageId = null): array
    {
        $messages = $this->messages;
        if ($messageId !== null) {
            $message = collect($messages)->firstWhere('id', $messageId);
            abort_if($message === null, 422, 'This message is no longer in the ticker group.');
            $messages = [$message];
        }

        return [
            'group_id' => $this->id, 'name' => $this->name, 'messages' => $messages, 'config' => $this->config,
            'text_width' => $textWidth, 'offset' => 0, 'anchor_at' => (int) round(microtime(true) * 1000),
            'playing' => true, 'playback_id' => (string) Str::uuid(),
        ];
    }

    public static function changePlayback(array $ticker, bool $playing, bool $restartFinished = true): array
    {
        $now = (int) round(microtime(true) * 1000);
        $distance = 1920 + $ticker['text_width'] + 96;
        $offset = $ticker['offset'] + ($ticker['playing'] ? max(0, $now - $ticker['anchor_at']) / 1000 * $ticker['config']['speed'] : 0);
        $offset = $ticker['config']['loop'] ? fmod($offset, $distance) : min($offset, $distance);
        abort_if(! $restartFinished && ($offset >= $distance || $playing === $ticker['playing']), 409, 'The ticker playback changed. Review its status.');
        if ($playing && $offset >= $distance) {
            $offset = 0;
        }

        return [...$ticker, 'offset' => $offset, 'anchor_at' => $now, 'playing' => $playing];
    }

    protected function casts(): array
    {
        return ['messages' => 'array', 'config' => 'array', 'revision' => 'integer'];
    }
}
