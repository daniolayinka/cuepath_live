<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConnectParticipation extends Model
{
    protected $fillable = ['meeting_id', 'user_id', 'connection_id', 'media_generation', 'status', 'camera_requested', 'requested_at', 'approved_at', 'consented_at', 'last_seen_at', 'left_at'];

    protected function casts(): array
    {
        return ['camera_requested' => 'boolean', 'requested_at' => 'datetime', 'approved_at' => 'datetime', 'consented_at' => 'datetime', 'last_seen_at' => 'datetime', 'left_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
