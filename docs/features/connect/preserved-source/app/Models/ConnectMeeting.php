<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConnectMeeting extends Model
{
    protected $attributes = ['status' => 'scheduled', 'revision' => 0, 'media_status' => 'unavailable'];

    protected $fillable = ['community_id', 'studio_user_id', 'title', 'status', 'scheduled_at', 'started_at', 'ended_at', 'generation', 'revision', 'capacity', 'media_status', 'media_heartbeat_at'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'media_heartbeat_at' => 'datetime', 'revision' => 'integer', 'capacity' => 'integer'];
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(ConnectCommunity::class, 'community_id');
    }

    public function participations(): HasMany
    {
        return $this->hasMany(ConnectParticipation::class, 'meeting_id');
    }
}
