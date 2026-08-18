<?php

namespace Tests\Feature\Complaint;

use App\Models\Complaint;
use App\Models\ComplaintType;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ComplaintLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate([
            'name' => 'student',
            'guard_name' => 'web',
        ]);

        Role::firstOrCreate([
            'name' => 'student',
            'guard_name' => 'api',
        ]);

        Role::firstOrCreate([
            'name' => 'employee',
            'guard_name' => 'web',
        ]);

        Role::firstOrCreate([
            'name' => 'employee',
            'guard_name' => 'api',
        ]);
    }

    private function createSector(
        int $sectorId = 1,
        string $name = 'Logistics Department'
    ): Sector {
        return Sector::create([
            'sector_id' => $sectorId,
            'name' => $name,
        ]);
    }

    private function createEmployee(
        int $sectorId
    ): User {

        $user = User::factory()->create([
            'sector_id' => $sectorId,
        ]);

        $user->syncRoles([
            'employee',
        ]);

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Create Complaint
    |--------------------------------------------------------------------------
    */

    private function createComplaint(
        User $employee,
        string $status = 'new'
    ): Complaint {

        $sector = Sector::find($employee->sector_id);

        if (!$sector) {
            $sector = $this->createSector();
            $employee->update([
                'sector_id' => $sector->sector_id,
            ]);
        }

        $complaintType = ComplaintType::create([
            'id' => fake()->unique()->numberBetween(100, 9999),
            'name' => 'Logistics',
        ]);

        return Complaint::create([

            'user_id' => $employee->id,

            'complaint_type_id' => $complaintType->id,

            'sector_id' => $sector->sector_id,

            'title' => 'Test Complaint',

            'description' => 'Test complaint description',

            'reference_number' => 'CMP-' . uniqid(),

            'status' => $status,

            'is_anonymous' => false,

            'location' => 'Main Branch',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Find Lock Route
    |--------------------------------------------------------------------------
    */

    private function lockRoute(): array
    {
        foreach (app('router')->getRoutes() as $route) {

            $action = $route->getActionName();

            if (str_contains($action, 'lockComplaint')) {

                return [
                    'uri' => '/' . ltrim($route->uri(), '/'),
                    'method' => $route->methods()[0],
                ];
            }
        }

        $this->fail(
            'Route for lockComplaint() was not found.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Find Renew Route
    |--------------------------------------------------------------------------
    */

    private function renewRoute(): array
    {
        foreach (app('router')->getRoutes() as $route) {

            $action = $route->getActionName();

            if (str_contains($action, 'renewLock')) {

                return [
                    'uri' => '/' . ltrim($route->uri(), '/'),
                    'method' => $route->methods()[0],
                ];
            }
        }

        $this->fail(
            'Route for renewLock() was not found.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Find Release Route
    |--------------------------------------------------------------------------
    */

    private function releaseRoute(): array
    {
        foreach (app('router')->getRoutes() as $route) {

            $action = $route->getActionName();

            if (str_contains($action, 'releaseLock')) {

                return [
                    'uri' => '/' . ltrim($route->uri(), '/'),
                    'method' => $route->methods()[0],
                ];
            }
        }

        $this->fail(
            'Route for releaseLock() was not found.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Lock Complaint
    |--------------------------------------------------------------------------
    */

    private function lockComplaint(
        User $employee,
        Complaint $complaint
    ) {
        $route = $this->lockRoute();

        return $this
            ->withoutMiddleware()
            ->actingAs($employee, 'api')
            ->json(
                $route['method'],
                $route['uri'],
                [
                    'reference_number' =>
                        $complaint->reference_number,
                ]
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Renew Lock
    |--------------------------------------------------------------------------
    */

    private function renewLock(
        User $employee,
        Complaint $complaint
    ) {
        $route = $this->renewRoute();

        return $this
            ->withoutMiddleware()
            ->actingAs($employee, 'api')
            ->json(
                $route['method'],
                $route['uri'],
                [
                    'reference_number' =>
                        $complaint->reference_number,
                ]
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Helper: Release Lock
    |--------------------------------------------------------------------------
    */

    private function releaseLock(
        User $employee,
        Complaint $complaint
    ) {
        $route = $this->releaseRoute();

        return $this
            ->withoutMiddleware()
            ->actingAs($employee, 'api')
            ->json(
                $route['method'],
                $route['uri'],
                [
                    'reference_number' =>
                        $complaint->reference_number,
                ]
            );
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 01
    |
    | Employee can lock unlocked complaint
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function employee_can_lock_unlocked_complaint(): void
    {
        $sector = $this->createSector();

        $employee = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee
        );

        $response = $this->lockComplaint(
            $employee,
            $complaint
        );

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Complaint locked successfully.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'locked_by' => $employee->id,
        ]);

        $this->assertNotNull(
            $complaint->fresh()->locked_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 02
    |
    | Same employee can reacquire lock
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function same_employee_can_reacquire_complaint_lock(): void
    {
        $sector = $this->createSector();

        $employee = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee
        );

        $this->lockComplaint(
            $employee,
            $complaint
        )->assertStatus(200);

        $response = $this->lockComplaint(
            $employee,
            $complaint
        );

        $response->assertStatus(200);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'locked_by' => $employee->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 03
    |
    | Another employee cannot lock locked complaint
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function another_employee_cannot_lock_locked_complaint(): void
    {
        $sector = $this->createSector();

        $employee1 = $this->createEmployee(
            $sector->sector_id
        );

        $employee2 = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee1
        );

        $this->lockComplaint(
            $employee1,
            $complaint
        )->assertStatus(200);

        $response = $this->lockComplaint(
            $employee2,
            $complaint
        );

        $response->assertStatus(423)
            ->assertJson([
                'status' => false,
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'locked_by' => $employee1->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 04
    |
    | Employee can renew own lock
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function employee_can_renew_own_lock(): void
    {
        $sector = $this->createSector();

        $employee = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee
        );

        $this->lockComplaint(
            $employee,
            $complaint
        )->assertStatus(200);

        $oldLockedAt = $complaint->fresh()->locked_at;

        sleep(1);

        $response = $this->renewLock(
            $employee,
            $complaint
        );

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Lock renewed.',
            ]);

        $newLockedAt = $complaint->fresh()->locked_at;

        $this->assertTrue(
            $newLockedAt->greaterThan($oldLockedAt)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 05
    |
    | Another employee cannot renew lock
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function another_employee_cannot_renew_lock(): void
    {
        $sector = $this->createSector();

        $employee1 = $this->createEmployee(
            $sector->sector_id
        );

        $employee2 = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee1
        );

        $this->lockComplaint(
            $employee1,
            $complaint
        )->assertStatus(200);

        $response = $this->renewLock(
            $employee2,
            $complaint
        );

        $response->assertStatus(423)
            ->assertJson([
                'status' => false,
                'message' =>
                    'You no longer hold the lock on this complaint.',
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 06
    |
    | Employee can release own lock
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function employee_can_release_own_lock(): void
    {
        $sector = $this->createSector();

        $employee = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee
        );

        $this->lockComplaint(
            $employee,
            $complaint
        )->assertStatus(200);

        $response = $this->releaseLock(
            $employee,
            $complaint
        );

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Lock released.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'locked_by' => null,
            'locked_at' => null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 07
    |
    | Another employee cannot release lock
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function another_employee_cannot_release_lock(): void
    {
        $sector = $this->createSector();

        $employee1 = $this->createEmployee(
            $sector->sector_id
        );

        $employee2 = $this->createEmployee(
            $sector->sector_id
        );

        $complaint = $this->createComplaint(
            $employee1
        );

        $this->lockComplaint(
            $employee1,
            $complaint
        )->assertStatus(200);

        $response = $this->releaseLock(
            $employee2,
            $complaint
        );

        $response->assertStatus(423)
            ->assertJson([
                'status' => false,
                'message' =>
                    'You do not hold the lock on this complaint.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'locked_by' => $employee1->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 08
    |
    | Non-existing complaint cannot be locked
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function non_existing_complaint_cannot_be_locked(): void
    {
        $sector = $this->createSector();

        $employee = $this->createEmployee(
            $sector->sector_id
        );

        $route = $this->lockRoute();

        $response = $this
            ->withoutMiddleware()
            ->actingAs($employee, 'api')
            ->json(
                $route['method'],
                $route['uri'],
                [
                    'reference_number' =>
                        'CMP-NOT-EXIST',
                ]
            );

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'reference_number',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 09
    |
    | Reference number is required
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function reference_number_is_required_when_locking(): void
    {
        $sector = $this->createSector();

        $employee = $this->createEmployee(
            $sector->sector_id
        );

        $route = $this->lockRoute();

        $response = $this
            ->withoutMiddleware()
            ->actingAs($employee, 'api')
            ->json(
                $route['method'],
                $route['uri'],
                []
            );

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'reference_number',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TEST 10
    |
    | Employee cannot lock complaint outside his sector
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function employee_cannot_lock_complaint_outside_his_sector(): void
    {
        $sector1 = $this->createSector(
            1,
            'Logistics Department'
        );

        $sector2 = $this->createSector(
            2,
            'Educational Department'
        );

        $employee = $this->createEmployee(
            $sector1->sector_id
        );

        /*
        | Complaint belongs to another sector.
        */

        $otherEmployee = $this->createEmployee(
            $sector2->sector_id
        );

        $complaint = $this->createComplaint(
            $otherEmployee
        );

        $response = $this->lockComplaint(
            $employee,
            $complaint
        );

        $response->assertStatus(403);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'locked_by' => null,
        ]);
    }
}