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

class ChangeComplaintStatusTest extends TestCase
{
    use RefreshDatabase;

    /*
    |--------------------------------------------------------------------------
    | Setup
    |--------------------------------------------------------------------------
    */

    protected function setUp(): void
    {
        parent::setUp();

        /*
        |--------------------------------------------------------------------------
        | Create student roles
        |--------------------------------------------------------------------------
        */

        Role::firstOrCreate([
            'name' => 'student',
            'guard_name' => 'web',
        ]);

        Role::firstOrCreate([
            'name' => 'student',
            'guard_name' => 'api',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Helper: Create User
    |--------------------------------------------------------------------------
    */

    private function createUser(): User
    {
        $user = User::factory()->create();

        $user->assignRole('student');

        return $user;
    }


    /*
    |--------------------------------------------------------------------------
    | Helper: Create Complaint
    |--------------------------------------------------------------------------
    */

    private function createComplaint(
        User $user,
        string $status = 'new'
    ): Complaint {

        $sector = Sector::create([
            'sector_id' => 1,
            'name' => 'Logistics Department',
        ]);

        $complaintType = ComplaintType::create([
            'id' => 1,
            'name' => 'Logistics',
        ]);

        return Complaint::create([

            'user_id' => $user->id,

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
    | Helper: Find changeStatus Route
    |--------------------------------------------------------------------------
    */

    private function changeStatusRoute(): array
    {
        foreach (app('router')->getRoutes() as $route) {

            $action = $route->getActionName();

            if (str_contains($action, 'changeStatus')) {

                return [
                    'uri' => '/' . ltrim($route->uri(), '/'),
                    'method' => $route->methods()[0],
                ];
            }
        }

        $this->fail(
            'Route for changeStatus() was not found.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Helper: Send Change Status Request
    |--------------------------------------------------------------------------
    */

    private function changeStatus(
        User $user,
        Complaint $complaint,
        string $status,
        ?string $note = null
    ) {
        $route = $this->changeStatusRoute();

        $payload = [
            'reference_number' => $complaint->reference_number,
            'status' => $status,
        ];

        if ($note !== null) {
            $payload['note'] = $note;
        }

        return $this
            ->withoutMiddleware()
            ->actingAs($user, 'api')
            ->json(
                $route['method'],
                $route['uri'],
                $payload
            );
    }


    /*
    |--------------------------------------------------------------------------
    | CS-01
    |
    | NEW → PROCESSING
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function student_can_change_new_complaint_to_processing(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'new'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'processing'
        );

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Status changed successfully',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'processing',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-02
    |
    | PROCESSING → RESOLVED
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function processing_complaint_can_be_resolved(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'processing'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'resolved'
        );

        $response->assertStatus(200);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'resolved',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-03
    |
    | NEW → REJECTED
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function new_complaint_can_be_rejected(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'new'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'rejected',
            'Complaint rejected during testing.'
        );

        $response->assertStatus(200);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'rejected',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-04
    |
    | NEW → FORWARDED
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function new_complaint_can_be_forwarded_to_manager(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'new'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'forwarded'
        );

        $response->assertStatus(200);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'forwarded',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-05
    |
    | NEW → RESOLVED
    |
    | Not allowed.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function new_complaint_cannot_be_resolved_directly(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'new'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'resolved'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'new',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-06
    |
    | RESOLVED → PROCESSING
    |
    | Closed complaint cannot be modified.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function resolved_complaint_cannot_be_modified(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'resolved'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'processing'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' =>
                    'This complaint is already closed and cannot be modified.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'resolved',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-07
    |
    | INVALID STATUS
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function invalid_status_is_rejected(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'new'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'invalid_status'
        );

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'status',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'new',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-08
    |
    | PROCESSING → FORWARDED
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function processing_complaint_can_be_forwarded_to_manager(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'processing'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'forwarded'
        );

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Status changed successfully',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'forwarded',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-09
    |
    | PROCESSING → REJECTED
    |
    | Not allowed.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function processing_complaint_cannot_be_rejected(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'processing'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'rejected'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' =>
                    'Only NEW complaints can be rejected.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'processing',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-10
    |
    | FORWARDED → PROCESSING
    |
    | Not allowed.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function forwarded_complaint_cannot_move_to_processing(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'forwarded'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'processing'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' =>
                    'Only NEW complaints can move to PROCESSING.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'forwarded',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-11
    |
    | REJECTED → PROCESSING
    |
    | Rejected complaints are closed.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function rejected_complaint_cannot_be_modified(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'rejected'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'processing'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' =>
                    'This complaint is already closed and cannot be modified.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'rejected',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-12
    |
    | PROCESSING → NEW
    |
    | Cannot revert back to NEW.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function processing_complaint_cannot_revert_to_new(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'processing'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'new'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' => 'Cannot revert back to NEW.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'processing',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | CS-13
    |
    | RESOLVED → REJECTED
    |
    | Resolved complaint cannot be modified.
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function resolved_complaint_cannot_be_rejected(): void
    {
        $user = $this->createUser();

        $complaint = $this->createComplaint(
            $user,
            'resolved'
        );

        $response = $this->changeStatus(
            $user,
            $complaint,
            'rejected'
        );

        $response->assertStatus(400)
            ->assertJson([
                'status' => false,
                'message' =>
                    'This complaint is already closed and cannot be modified.',
            ]);

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'resolved',
        ]);
    }
}