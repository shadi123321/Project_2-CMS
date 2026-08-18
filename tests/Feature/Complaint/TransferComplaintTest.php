<?php

namespace Tests\Feature\Complaint;

use Tests\TestCase;
use App\Models\User;
use App\Models\Sector;
use App\Models\Complaint;
use App\Models\ComplaintType;
use App\Services\ComplaintLockService;
use App\Models\ComplaintStatusHistory;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use Spatie\Permission\Models\Role;

class TransferComplaintTest extends TestCase
{
    use RefreshDatabase;

    protected Sector $sector1;
    protected Sector $sector2;

    protected User $employee;
    protected User $colleague;
    protected User $otherEmployee;
    protected User $student;

    protected Complaint $complaint;
    protected ComplaintType $complaintType;

    protected function setUp(): void
    {
        parent::setUp();

        /*
        |--------------------------------------------------------------------------
        | Ignore Middleware
        |--------------------------------------------------------------------------
        |
        | We are testing the transfer logic itself.
        | JWT / verified / role middleware are not tested here.
        |
        */

        $this->withoutMiddleware();

        /*
        |--------------------------------------------------------------------------
        | Roles
        |--------------------------------------------------------------------------
        */

        Role::firstOrCreate([
            'name' => 'student',
            'guard_name' => 'web',
        ]);

        Role::firstOrCreate([
            'name' => 'employee',
            'guard_name' => 'web',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Sectors
        |--------------------------------------------------------------------------
        */

        $this->sector1 = Sector::create([
            'name' => 'Educational Department',
            'description' => 'Educational sector',
        ]);

        $this->sector2 = Sector::create([
            'name' => 'Administrative Department',
            'description' => 'Administrative sector',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Student
        |--------------------------------------------------------------------------
        */

        $this->student = User::create([
            'name' => 'Test Student',
            'email' => 'student@test.com',
            'password' => Hash::make('password'),
            'sector_id' => $this->sector1->sector_id,
        ]);

        $this->student->assignRole('student');

        /*
        |--------------------------------------------------------------------------
        | Employee
        |--------------------------------------------------------------------------
        */

        $this->employee = User::create([
            'name' => 'Employee One',
            'email' => 'employee1@test.com',
            'password' => Hash::make('password'),
            'sector_id' => $this->sector1->sector_id,
        ]);

        $this->employee->assignRole('employee');

        /*
        |--------------------------------------------------------------------------
        | Colleague - Same Sector
        |--------------------------------------------------------------------------
        */

        $this->colleague = User::create([
            'name' => 'Employee Two',
            'email' => 'employee2@test.com',
            'password' => Hash::make('password'),
            'sector_id' => $this->sector1->sector_id,
        ]);

        $this->colleague->assignRole('employee');

        /*
        |--------------------------------------------------------------------------
        | Employee - Different Sector
        |--------------------------------------------------------------------------
        */

        $this->otherEmployee = User::create([
            'name' => 'Employee Three',
            'email' => 'employee3@test.com',
            'password' => Hash::make('password'),
            'sector_id' => $this->sector2->sector_id,
        ]);

        $this->otherEmployee->assignRole('employee');

        /*
        |--------------------------------------------------------------------------
        | Complaint Type
        |--------------------------------------------------------------------------
        */

        $this->complaintType = ComplaintType::create([
            'name' => 'Educational',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Complaint
        |--------------------------------------------------------------------------
        */

        $this->complaint = Complaint::create([
            'title' => 'Test Complaint',

            'reference_number' => 'CMP-' . uniqid(),

            'user_id' => $this->student->id,

            'is_anonymous' => false,

            'sector_id' => $this->sector1->sector_id,

            'complaint_type_id' => $this->complaintType->id,

            'description' => 'Test complaint description',

            'status' => 'new',

            'priority' => 'normal',

            'locked_by' => null,

            'locked_at' => null,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Employee can transfer complaint to colleague
    |--------------------------------------------------------------------------
    */

    public function test_employee_can_transfer_complaint_to_colleague(): void
    {
        $this->actingAs($this->employee);

        /*
        | Employee must own the complaint lock first
        */

        app(ComplaintLockService::class)->acquireLock(
            $this->complaint->reference_number,
            $this->employee->id
        );

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->colleague->id,
        ]);

        $response->assertStatus(200);

        $this->complaint->refresh();

        $this->assertEquals(
            'new',
            $this->complaint->status
        );

        $this->assertEquals(
            $this->colleague->id,
            $this->complaint->locked_by
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Employee cannot transfer complaint outside his sector
    |--------------------------------------------------------------------------
    */

    public function test_employee_cannot_transfer_complaint_outside_his_sector(): void
    {
        $this->actingAs($this->employee);

        /*
        | Move complaint to another sector
        */

        $this->complaint->update([
            'sector_id' => $this->sector2->sector_id,
        ]);

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->colleague->id,
        ]);

        $response->assertStatus(403);
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Employee cannot transfer to colleague from another sector
    |--------------------------------------------------------------------------
    */

    public function test_employee_cannot_transfer_to_colleague_from_another_sector(): void
    {
        $this->actingAs($this->employee);

        /*
        | Employee owns the lock
        */

        app(ComplaintLockService::class)->acquireLock(
            $this->complaint->reference_number,
            $this->employee->id
        );

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->otherEmployee->id,
        ]);

        $response->assertStatus(422);

        $response->assertJson([
            'status' => false,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Cannot transfer to non-existing colleague
    |--------------------------------------------------------------------------
    */

    public function test_cannot_transfer_to_non_existing_colleague(): void
    {
        $this->actingAs($this->employee);

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => 999999,
        ]);

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'colleague_id',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Reference number is required
    |--------------------------------------------------------------------------
    */

    public function test_reference_number_is_required_when_transferring(): void
    {
        $this->actingAs($this->employee);

        $response = $this->putJson('/api/transferToColleague', [
            'colleague_id' => $this->colleague->id,
        ]);

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'reference_number',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 6. Colleague ID is required
    |--------------------------------------------------------------------------
    */

    public function test_colleague_id_is_required_when_transferring(): void
    {
        $this->actingAs($this->employee);

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
        ]);

        $response->assertStatus(422);

        $response->assertJsonValidationErrors([
            'colleague_id',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 7. Employee cannot transfer complaint without lock
    |--------------------------------------------------------------------------
    */

    public function test_employee_cannot_transfer_complaint_without_lock(): void
    {
        $this->actingAs($this->employee);

        /*
        | Do NOT acquire the lock.
        */

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->colleague->id,
        ]);

        /*
        | The lock service/controller should reject the operation.
        |
        | We don't force a specific error code because the actual
        | ComplaintLockService implementation determines it.
        */

        $this->assertNotEquals(
            200,
            $response->status()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 8. Employee cannot transfer complaint to himself
    |--------------------------------------------------------------------------
    */

    public function test_employee_cannot_transfer_complaint_to_himself(): void
    {
        $this->actingAs($this->employee);

        /*
        | Employee owns the complaint lock
        */

        app(ComplaintLockService::class)->acquireLock(
            $this->complaint->reference_number,
            $this->employee->id
        );

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->employee->id,
        ]);

        /*
        | Controller currently doesn't explicitly prevent this,
        | therefore we only require that the transfer is not successful.
        */

        $this->assertNotEquals(
            200,
            $response->status()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 9. Transfer creates status history
    |--------------------------------------------------------------------------
    */

    public function test_transferring_complaint_creates_status_history(): void
    {
        $this->actingAs($this->employee);

        /*
        | Employee owns the complaint lock
        */

        app(ComplaintLockService::class)->acquireLock(
            $this->complaint->reference_number,
            $this->employee->id
        );

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->colleague->id,
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas(
            'complaint_status_histories',
            [
                'complaint_id' => $this->complaint->id,
                'handled_by' => $this->employee->id,
                'status' => 'new',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 10. Transferred complaint is locked by new colleague
    |--------------------------------------------------------------------------
    */

    public function test_transferred_complaint_is_locked_by_new_colleague(): void
    {
        $this->actingAs($this->employee);

        /*
        | Employee owns the complaint lock
        */

        app(ComplaintLockService::class)->acquireLock(
            $this->complaint->reference_number,
            $this->employee->id
        );

        $response = $this->putJson('/api/transferToColleague', [
            'reference_number' => $this->complaint->reference_number,
            'colleague_id' => $this->colleague->id,
        ]);

        $response->assertStatus(200);

        $this->complaint->refresh();

        /*
        | Complaint should now be locked by colleague
        */

        $this->assertEquals(
            $this->colleague->id,
            $this->complaint->locked_by
        );

        /*
        | Status should return to new
        */

        $this->assertEquals(
            'new',
            $this->complaint->status
        );
    }
}