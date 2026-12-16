<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConnectCommunity extends Model
{
    protected $fillable = ['workspace_id', 'name', 'slug', 'description'];

    public function memberships(): HasMany
    {
        return $this->hasMany(ConnectMembership::class, 'community_id');
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(ConnectMeeting::class, 'community_id');
    }
}
