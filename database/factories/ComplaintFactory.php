<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\User;
use App\Models\Sector;
use App\Models\ComplaintType;
use App\Models\Complaint;

class ComplaintFactory extends Factory
{
    protected $model = Complaint::class;
    public function definition(): array
    {
        // Try to get an existing student user, create one if none exist
        $user = User::where('Role_status', 0)->inRandomOrder()->first() ?? User::factory();
        // Try to get an existing sector, create one if none exist
        $sector = Sector::inRandomOrder()->first() ?? Sector::factory();

        // Try to get an existing complaint type, create one if none exist
        $type = ComplaintType::inRandomOrder()->first() ?? ComplaintType::factory();

        return [
            'reference_number' => strtoupper(fake()->unique()->bothify('CMP-####')),
            
            // Fixed column references
            'user_id' => $user->id,
            'sector_id' => $sector->sector_id, 
            'complaint_type_id' => $type->id,

            'location' => fake()->address(),
            'description' => fake()->paragraph(),
            'status' => fake()->randomElement(['new', 'processing', 'resolved','forwarded', 'rejected']),
        ];
    }
}