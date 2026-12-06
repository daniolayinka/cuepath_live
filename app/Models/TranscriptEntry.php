<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TranscriptEntry extends Model
{
    use HasUuids;

    protected $fillable = ['id', 'session_id', 'sequence', 'body', 'language', 'captured_at'];

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }
}
