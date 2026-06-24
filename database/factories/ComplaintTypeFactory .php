<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\ComplaintType;

class ComplaintTypeFactory extends Factory
{
    protected $model = ComplaintType::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement([
                'Logistics',
                'Educational',
                'Administrative',
            ]),
        ];
    }
}