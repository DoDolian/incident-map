<?php

namespace Database\Factories;

use App\Models\Incident;
use Illuminate\Database\Eloquent\Factories\Factory;
use MatanYadaev\EloquentSpatial\Enums\Srid;
use MatanYadaev\EloquentSpatial\Objects\Point;

/**
 * @extends Factory<Incident>
 */
class IncidentFactory extends Factory
{
    protected $model = Incident::class;

    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'anamnesis' => fake()->paragraph(),
            'address' => fake()->optional()->address(),
            'occured_on' => now(),
            'location' => new Point(
                fake()->latitude(55.5, 55.9),
                fake()->longitude(37.3, 37.9),
                Srid::WGS84
            ),
        ];
    }
}
