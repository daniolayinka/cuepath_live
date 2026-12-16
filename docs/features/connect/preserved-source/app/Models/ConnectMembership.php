<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConnectMembership extends Model
{
    protected $attributes = ['status' => 'active'];

    protected $fillable = ['community_id', 'user_id', 'status'];
}
