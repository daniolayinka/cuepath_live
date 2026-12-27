<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LiveInput extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'group_id', 'name', 'type', 'receiver_url', 'is_phone_camera'];

    protected $hidden = ['receiver_url'];

    protected $appends = ['has_receiver_link'];

    protected function casts(): array
    {
        return ['receiver_url' => 'encrypted', 'is_phone_camera' => 'boolean'];
    }

    public function getHasReceiverLinkAttribute(): bool
    {
        return filled($this->getRawOriginal('receiver_url'));
    }
}
