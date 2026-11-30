<?php

namespace Database\Factories;

use App\Models\Blueprint;
use App\Models\Floor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Blueprint>
 */
class BlueprintFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => Str::uuid(),
            'floor_id' => Floor::factory(),
            'name' => 'Planta '.fake()->unique()->word(),
            'file_type' => 'pdf',
            'width' => 1600,
            'height' => 1000,
            'version' => 1,
        ];
    }
}
