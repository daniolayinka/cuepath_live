<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConnectProductionCommand extends Model
{
    protected $fillable = ['id', 'meeting_id', 'actor_id', 'participation_id', 'generation', 'revision', 'action', 'status', 'payload', 'failure', 'expires_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'revision' => 'integer', 'expires_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public $incrementing = false;

    protected $keyType = 'string';
}
