<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

use App\Models\User;
use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintStatusHistory;

use Database\Seeders\SectorSeeder;
use Database\Seeders\ComplaintTypeSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\AdminSeeder;
use Database\Seeders\MayaSeeder;


class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SectorSeeder::class,
            ComplaintTypeSeeder::class,
            AdminSeeder::class,
            MayaSeeder::class


        ]);

        /*
        |--------------------------------------
        | 1. Create Users
        |--------------------------------------
        */
        $students = User::factory(30)->create();
        $employees = User::factory(20)->employee()->create();

        /*
        |--------------------------------------
        | 2. Create Complaints ONLY for students
        |--------------------------------------
        */
        $complaints = collect();

        foreach ($students as $student) {
            $studentComplaints = Complaint::factory()
                ->count(10) // أكثر من 10 شكاوى لكل طالب
                ->state([
                    'user_id' => $student->id,
                ])
                ->create();

            $complaints = $complaints->merge($studentComplaints);
        }

        /*
        |--------------------------------------
        | 3. Attachments (linked to complaints)
        |--------------------------------------
        */
        foreach ($complaints as $complaint) {
            ComplaintAttachment::factory()
                ->count(1)
                ->state([
                    'complaint_id' => $complaint->id,
                ])
                ->create();
        }

        /*
        |--------------------------------------
        | 4. Status history (linked properly)
        |--------------------------------------
        */
        foreach ($complaints as $complaint) {
            ComplaintStatusHistory::factory()
                ->count(rand(1, 3))
                ->state([
                    'complaint_id' => $complaint->id,
                ])
                ->create();
        }
    }
}