<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TranscriptGroup extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'user_id', 'config'];

    protected function casts(): array
    {
        return ['config' => 'array'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TranscriptEntry::class)->orderBy('captured_at')->orderBy('sequence')->orderBy('id');
    }
}
