<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
class MayaSeeder extends Seeder
{
    public function run(): void
    {
        //  $student = User::where('email', 'student@test.com')->first();
        // لا تنشئ مستخدم جديد إذا كان موجودًا
        if (!User::where('email', 'mayaalkadi5@gmail.com')->exists()) {
            $student = User::create([
                'name'              => 'Student_Experimental',
                'email'             => 'mayaalkadi5@gmail.com',
                'password'          => Hash::make('12345'),
                'university_id' =>123456789,
                'Role_status' => 0,

             ]);

            // ⚠️ إصلاح — نفس مشكلة AdminSeeder: email_verified_at مو
            // بـ $fillable، فـ create([...]) كان يتجاهله بصمت
            $student->email_verified_at = now();
            $student->save();

            $student->assignRole('student'); // Spatie
        }
    }
}
