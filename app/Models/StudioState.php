<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudioState extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['output_token'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'branding' => 'array', 'revision' => 'integer', 'fade_ms' => 'integer', 'reduced_motion' => 'boolean'];
    }

    public function livePayload(): array
    {
        return $this->only('snapshot', 'revision', 'fade_ms', 'reduced_motion');
    }

    public static function defaultBranding(): array
    {
        return ['name' => 'NewTribes Assembly', 'background' => '#172239', 'foreground' => '#FFFFFF', 'accent' => '#B89A5A', 'logo_id' => null];
    }
}
