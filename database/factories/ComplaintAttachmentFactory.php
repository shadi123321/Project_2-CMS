<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\Complaint;

class ComplaintAttachmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'complaint_id' =>
                Complaint::inRandomOrder()->first()?->id
                ?? Complaint::factory(),

            'file_path' => 'complaints/' . fake()->uuid() . '.jpg',

            'file_name' => fake()->word() . '.jpg',

            'file_type' => fake()->randomElement(['image', 'document']),
        ];
    }
}