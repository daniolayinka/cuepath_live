<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class GraphicItemFactory extends Factory
{
    public function definition(): array
    {
        return ['kind' => 'lower_third', 'title' => fake()->sentence(3), 'config' => ['name' => fake()->name(), 'subtitle' => 'Speaker', 'body' => '', 'reference' => '', 'template' => 'plain', 'layout' => 'lower', 'background' => '#172239', 'foreground' => '#FFFFFF', 'accent' => '#B89A5A', 'logo_id' => null, 'font_size' => 80], 'sections' => []];
    }
}
