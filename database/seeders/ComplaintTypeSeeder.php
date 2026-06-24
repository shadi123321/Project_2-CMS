<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ComplaintType;

class ComplaintTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [

            'Logistics',

            'Educational',

            'Administrative',
        ];

        foreach ($types as $type) {

            ComplaintType::create([
                'name' => $type,
            ]);
        }
    }
}