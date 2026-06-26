<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\User;
use App\Models\Complaint;

class ComplaintStatusHistoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'complaint_id' =>
                Complaint::inRandomOrder()->first()?->id
                ?? Complaint::factory(),

            'handled_by' =>
                User::whereIn('Role_status', [1, 2])
                    ->inRandomOrder()
                    ->first()?->id
                ?? User::factory(),

            'status' => fake()->randomElement([
                'new',
                'processing',
                'resolved',
                'rejected'
            ]),

            'note' => fake()->sentence(),

            'changed_at' => now(),
        ];
    }
}