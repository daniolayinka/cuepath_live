<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'group_id', 'title', 'kind', 'source', 'status', 'url', 'path', 'content_type', 'size', 'metadata'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'size' => 'integer'];
    }
}
