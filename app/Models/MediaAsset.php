<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'group_id', 'title', 'kind', 'source', 'status', 'url', 'path', 'content_type', 'size', 'metadata', 'presenter_notes'];

    protected $hidden = ['path', 'presenter_notes'];

    public function contentVersion(): string
    {
        return hash('sha256', json_encode($this->only('id', 'group_id', 'kind', 'title', 'source', 'url', 'path', 'status', 'size', 'metadata'), JSON_THROW_ON_ERROR));
    }

    protected function casts(): array
    {
        return ['presenter_notes' => 'array', 'metadata' => 'array', 'size' => 'integer'];
    }
}
