<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\User;
use App\Models\Sector;
use App\Models\ComplaintType;

class ComplaintFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference_number' => strtoupper('CMP-' . fake()->unique()->numerify('#####')),

            'user_id' => User::where('Role_status', 0)->inRandomOrder()->first()?->id
                ?? User::factory(),

            'sector_id' => Sector::inRandomOrder()->first()?->sector_id
                ?? Sector::factory(),

            'complaint_type_id' => ComplaintType::inRandomOrder()->first()?->id
                ?? ComplaintType::factory(),

             'title' => fake()->sentence(3),

            'description' => fake()->paragraph(),

            'status' => fake()->randomElement([
                'new',
                'processing',
                'resolved',
                'forwarded',
                'rejected'
            ]),
        ];
    }
}