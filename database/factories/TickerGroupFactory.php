<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TickerGroupFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'name' => 'Sunday announcements', 'messages' => [['id' => (string) Str::uuid(), 'body' => 'Welcome to our service']], 'config' => ['speed' => 80, 'direction' => 'left', 'position' => 'bottom', 'loop' => true, 'background' => '#172239', 'foreground' => '#FFFFFF', 'font_size' => 40, 'font_family' => 'Arial']];
    }
}
