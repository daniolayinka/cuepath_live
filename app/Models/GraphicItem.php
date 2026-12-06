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

    protected function casts(): array
    {
        return ['import_source' => 'array', 'config' => 'array', 'sections' => 'array', 'people' => 'array', 'excerpts' => 'array'];
    }
}
