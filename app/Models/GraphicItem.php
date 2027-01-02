<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GraphicItem extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $item): void {
            if ($item->user_id === null && auth()->user()) {
                $item->user_id = auth()->user()->workspaceId();
            }
        });
    }

    public function contentVersion(): string
    {
        return hash('sha256', json_encode($this->only('id', 'kind', 'title', 'artist', 'lyrics', 'sections', 'excerpts', 'people', 'config'), JSON_THROW_ON_ERROR));
    }

    protected function casts(): array
    {
        return ['import_source' => 'array', 'config' => 'array', 'sections' => 'array', 'people' => 'array', 'excerpts' => 'array'];
    }
}
