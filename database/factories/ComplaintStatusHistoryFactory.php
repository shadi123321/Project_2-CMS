<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\User;
use App\Models\Complaint;
use App\Models\ComplaintStatusHistory;

class ComplaintStatusHistoryFactory extends Factory
{
    protected $model = ComplaintStatusHistory::class;

    public function definition(): array
    {
        $employee = User::whereIn('Role_status', [1, 2])->inRandomOrder()->first();
        $complaint = Complaint::inRandomOrder()->first() ?? Complaint::factory();

        // Safe check whether your complaint key is 'id' or 'complaint_id'
      $complaint = Complaint::inRandomOrder()->first();

return [
    'complaint_id' => $complaint?->id,
    'handled_by' => $employee?->id,
    'status' => fake()->randomElement(['new', 'processing', 'resolved', 'rejected']),
    'note' => fake()->sentence(),
    'changed_at' => now(),
];
    }
}