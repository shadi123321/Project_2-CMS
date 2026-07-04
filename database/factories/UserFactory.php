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
    | Roles Assignment
    |--------------------------------------------------------------------------
    */
    public function configure()
    {
        return $this->afterCreating(function ($user) {

            match ($user->Role_status) {
                0 => $user->assignRole('student'),
                1 => $user->assignRole('employee'),
                2 => $user->assignRole('admin'),
            };
        });
    }
}