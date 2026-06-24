<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;

class ComplaintAttachmentFactory extends Factory
{
    protected $model = ComplaintAttachment::class;

    public function definition(): array
    {
        $complaint = Complaint::inRandomOrder()->first() ?? Complaint::factory();
        $complaintKey = $complaint->complaint_id ?? $complaint->id;

        return [
            'complaint_id' => $complaintKey,
            'file_path' => 'uploads/' . fake()->image('public/uploads', 640, 480, null, false),
            'type' => fake()->randomElement(['image', 'document']),
        ];
    }
}