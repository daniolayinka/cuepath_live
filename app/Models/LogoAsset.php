<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class LogoAsset extends Model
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

    protected $appends = ['url'];

    public static function workspaceSelection(User $user): ?self
    {
        $branding = StudioState::where('user_id', $user->workspaceId())->value('branding');
        $id = $branding['logo_id'] ?? null;

        return $id ? static::where('user_id', $user->workspaceId())->find($id) : null;
    }

    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
