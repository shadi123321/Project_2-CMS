<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Sector;

class SectorSeeder extends Seeder
{
    public function run(): void
    {
        $sectors = [

            [
                'name' => 'Logistics Department',
                'description' => 'Handles logistics and technical complaints',
            ],

            [
                'name' => 'Educational Department',
                'description' => 'Handles educational complaints',
            ],

            [
                'name' => 'Administration Department',
                'description' => 'Handles administrative complaints',
            ],
        ];

        foreach ($sectors as $sector) {

            Sector::create($sector);
        }
    }
}