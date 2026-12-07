<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TickerGroup extends Model
{
    use HasFactory, HasUuids;

    protected $attributes = ['revision' => 1];

    protected $fillable = ['user_id', 'name', 'messages', 'config', 'revision'];

    protected function casts(): array
    {
        return ['messages' => 'array', 'config' => 'array', 'revision' => 'integer'];
    }
}
