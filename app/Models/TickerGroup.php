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

    public function playbackSnapshot(float $textWidth): array
    {
        return [
            'group_id' => $this->id, 'name' => $this->name, 'messages' => $this->messages, 'config' => $this->config,
            'text_width' => $textWidth, 'offset' => 0, 'anchor_at' => (int) round(microtime(true) * 1000),
            'playing' => true, 'playback_id' => (string) Str::uuid(),
        ];
    }

    protected function casts(): array
    {
        return ['messages' => 'array', 'config' => 'array', 'revision' => 'integer'];
    }
}
