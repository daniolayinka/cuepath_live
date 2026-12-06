<?php

namespace Database\Factories;

use App\Models\StudioState;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class StudioStateFactory extends Factory
{
    public function definition(): array
    {
        return ['id' => 1, 'user_id' => auth()->id(), 'output_token' => Str::random(64), 'branding' => StudioState::defaultBranding(), 'snapshot' => null];
    }
}
