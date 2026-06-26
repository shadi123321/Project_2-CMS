<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Sector;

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
            'Role_status' => 0,
            'academic_year' => $academicYear,
            'specialization' => $academicYear >= 4 ? fake()->randomElement(['AI', 'SE', 'NE']) : null,
            'sector_id' => null,
        ];
    }
    private function generateUniversityId(): string
{
    return (string) fake()->unique()->numerify('#########'); // 9 digits
}

    public function employee()
    {
        return $this->state(function () {
            // FIXED: Using sector_id primary key name
            $sector = Sector::inRandomOrder()->first();
            return [
                'Role_status' => 1,
                'academic_year' => null,
                'specialization' => null,
                'sector_id' => $sector ? $sector->sector_id : Sector::factory(),
            ];
        });
    }

    public function admin()
    {
        return $this->state(function () {
            return [
                'Role_status' => 2,
                'academic_year' => null,
                'specialization' => null,
                'sector_id' => null,
            ];
        });
    }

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