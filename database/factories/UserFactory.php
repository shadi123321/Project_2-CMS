<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Sector;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        $academicYear = fake()->numberBetween(1, 5);

        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),

            'university_id' => $this->generateUniversityId(),

            'password' => Hash::make('password'),

            // ⚠️ إصلاح — كان محذوفاً بالكامل من هاي النسخة! بدونه، كل
            // مستخدم تجريبي (طالب أو موظف) بينخلق بـ email_verified_at =
            // null، يعني كل واحد فيهم رح يحتاج يوثّق إيميله عبر OTP قبل
            // ما يقدر يستخدم أي رابط محمي بـ middleware('verified') —
            // وهاي مشكلة فعلية لأي حساب تجريبي بالسيدر (مش بس الأدمن).
            'email_verified_at' => null,

            // Roles
            'Role_status' => 0, // student by default

            // Account status (NEW)
            'is_active' => true,

            // Rating (NEW - usually null for students)
            'manager_rating' => null,

            // Student info
            'academic_year' => $academicYear,
            'specialization' => $academicYear >= 4
                ? fake()->randomElement(['AI', 'SE', 'NE'])
                : null,

            // Sector (nullable)
            'sector_id' => null,
        ];
    }

    /**
     * Generate 9-digit university ID
     */
    private function generateUniversityId(): string
    {
        return (string) fake()->unique()->numerify('#########');
    }

    /*
    |--------------------------------------------------------------------------
    | Employee State
    |--------------------------------------------------------------------------
    */
    public function employee()
    {
        return $this->state(function () {

            $sector = Sector::inRandomOrder()->first();

            return [
                      'email_verified_at' => now(),

                'Role_status' => 1,
                'is_active' => true,

                'academic_year' => null,
                'specialization' => null,

                'manager_rating' => fake()->numberBetween(1, 5),

                'sector_id' => $sector?->sector_id,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Admin State
    |--------------------------------------------------------------------------
    */
    public function admin()
    {
        return $this->state(function () {
            return [

                'Role_status' => 2,
                'is_active' => true,

                'academic_year' => null,
                'specialization' => null,

                'manager_rating' => null,

                'sector_id' => null,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Manager State
    |--------------------------------------------------------------------------
    */
    public function manager()
    {
        // ⚠️ إضافة — هاي الحالة كانت غير موجودة إطلاقاً بهاي النسخة، يعني
        // ما كان في أي طريقة تنشئ Manager تجريبي عبر الفاكتوري من الأساس
        return $this->state(function () {
            return [
                            'email_verified_at' => now(),

                'Role_status' => 3,
                'is_active' => true,

                'academic_year' => null,
                'specialization' => null,

                'manager_rating' => null,

                'sector_id' => null,
            ];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Roles Assignment
    |--------------------------------------------------------------------------
    */
    public function configure()
    {
        return $this->afterCreating(function ($user) {

            // ⚠️ إصلاح — match() بدون default كان رح يرمي
            // UnhandledMatchError (خطأ 500 كامل يوقف التنفيذ) لأي قيمة
            // غير 0/1/2 — بالضبط الحالة اللي كنا رح نوصلها بإضافة manager
            // (Role_status = 3) لو ما ضفنا هاد الـ default
            match ($user->Role_status) {
                0 => $user->assignRole('student'),
                1 => $user->assignRole('employee'),
                2 => $user->assignRole('admin'),
                3 => $user->assignRole('manager'),
                default => null,
            };
        });
    }
}
