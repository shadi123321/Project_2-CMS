<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\ComplaintType;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudentComplaintStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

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
    | Helper Methods
    |--------------------------------------------------------------------------
    */

    private function createStudent(): User
    {
        $user = User::factory()->create();

        $user->assignRole('student');

        return $user;
    }

    private function createLogisticsSector(): Sector
    {
        return Sector::create([
            'sector_id' => 1,
            'name' => 'Logistics Department',
        ]);
    }

    private function createLogisticsComplaintType(): ComplaintType
    {
        return ComplaintType::create([
            'id' => 1,
            'name' => 'Logistics',
        ]);
    }

    private function validPayload(ComplaintType $complaintType): array
    {
        return [
            'title' => 'مشكلة في التسليم والشحن',

            'complaint_type_id' => $complaintType->id,

            'description' => 'تفاصيل المشكلة هنا بشكل كامل للاختبار.',

            'is_anonymous' => false,

            'location' => 'الفرع الرئيسي',
        ];
    }

    private function postStore(User $user, array $payload)
    {
        return $this->withoutMiddleware()
            ->actingAs($user, 'api')
            ->postJson('/api/store', $payload);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-01
    | إنشاء شكوى صحيحة بدون مرفقات
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_01_student_can_create_complaint_without_attachments(): void
    {
        $user = $this->createStudent();

        $sector = $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201)
            ->assertJson([
                'status' => true,
                'message' => 'Complaint submitted successfully',
                'data' => [
                    'title' => 'مشكلة في التسليم والشحن',
                    'status' => 'new',
                ],
            ]);

        $this->assertDatabaseHas('complaints', [
            'title' => 'مشكلة في التسليم والشحن',
            'user_id' => $user->id,
            'sector_id' => $sector->sector_id,
            'status' => 'new',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-02
    | إنشاء شكوى مع مرفق
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_02_student_can_create_complaint_with_attachment(): void
    {
        $user = $this->createStudent();

        $sector = $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $file = UploadedFile::fake()->create(
            'complaint.jpg',
            100,
            'image/jpeg'
        );

        $payload = $this->validPayload($complaintType);

        $payload['attachments'] = [$file];

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201);

        $complaint = Complaint::first();

        $this->assertNotNull($complaint);

        $this->assertCount(1, $complaint->attachments);

        Storage::disk('public')->assertExists(
            $complaint->attachments->first()->file_path
        );

        $this->assertDatabaseHas('complaints', [
            'user_id' => $user->id,
            'sector_id' => $sector->sector_id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-03
    | إنشاء شكوى بخمسة مرفقات
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_03_student_can_create_complaint_with_five_attachments(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $files = [
            UploadedFile::fake()->create(
                'file1.png',
                100,
                'image/png'
            ),

            UploadedFile::fake()->create(
                'file2.jpg',
                100,
                'image/jpeg'
            ),

            UploadedFile::fake()->create(
                'file3.pdf',
                100,
                'application/pdf'
            ),

            UploadedFile::fake()->create(
                'file4.docx',
                100,
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            ),

            UploadedFile::fake()->create(
                'file5.jpg',
                100,
                'image/jpeg'
            ),
        ];

        $payload = $this->validPayload($complaintType);

        $payload['attachments'] = $files;

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201);

        $complaint = Complaint::first();

        $this->assertNotNull($complaint);

        $this->assertCount(5, $complaint->attachments);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-04
    | أكثر من خمسة مرفقات
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_04_student_cannot_create_complaint_with_more_than_five_attachments(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $files = [];

        for ($i = 1; $i <= 6; $i++) {
            $files[] = UploadedFile::fake()->create(
                "file{$i}.jpg",
                100,
                'image/jpeg'
            );
        }

        $payload = $this->validPayload($complaintType);

        $payload['attachments'] = $files;

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-05
    | نوع شكوى غير موجود
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_05_student_cannot_create_complaint_with_invalid_complaint_type(): void
    {
        $user = $this->createStudent();

        $payload = [
            'title' => 'مشكلة في التسليم والشحن',

            'complaint_type_id' => 99999,

            'description' => 'تفاصيل المشكلة هنا.',

            'is_anonymous' => false,

            'location' => 'الفرع الرئيسي',
        ];

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-06
    | نوع شكوى بدون Sector
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_06_student_cannot_create_complaint_when_type_has_no_sector(): void
    {
        $user = $this->createStudent();

        /*
         * نوع الشكوى موجود، ولكن اسمه غير موجود
         * في خريطة ربط Complaint Type → Sector
         */
        $complaintType = ComplaintType::create([
            'id' => 1,
            'name' => 'Unknown Type',
        ]);

        $payload = $this->validPayload($complaintType);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-07
    | العنوان مفقود
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_07_student_cannot_create_complaint_without_title(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        unset($payload['title']);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'title',
            ]);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-08
    | الوصف مفقود
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_08_student_cannot_create_complaint_without_description(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        unset($payload['description']);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'description',
            ]);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-09
    | مرفق بصيغة غير مسموحة
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_09_student_cannot_upload_invalid_attachment_type(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $file = UploadedFile::fake()->create(
            'virus.exe',
            100,
            'application/x-msdownload'
        );

        $payload = $this->validPayload($complaintType);

        $payload['attachments'] = [$file];

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-10
    | حجم المرفق أكبر من 5MB
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_10_student_cannot_upload_attachment_larger_than_five_mb(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        /*
         * 5121 KB > 5 MB
         */
        $file = UploadedFile::fake()->create(
            'large.pdf',
            5121,
            'application/pdf'
        );

        $payload = $this->validPayload($complaintType);

        $payload['attachments'] = [$file];

        $response = $this->postStore($user, $payload);

        $response->assertStatus(422);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-11
    | شكوى مجهولة الهوية
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_11_student_can_create_anonymous_complaint(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        $payload['is_anonymous'] = true;

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('complaints', [
            'user_id' => $user->id,
            'is_anonymous' => true,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-12
    | الرقم المرجعي
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_12_complaint_has_unique_reference_number(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201);

        $complaint = Complaint::first();

        $this->assertNotNull($complaint->reference_number);

        $this->assertMatchesRegularExpression(
            '/^CMP-\d{5}$/',
            $complaint->reference_number
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TS-13
    | الحالة الابتدائية
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_13_complaint_initial_status_is_new(): void
    {
        $user = $this->createStudent();

        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('complaints', [
            'user_id' => $user->id,
            'status' => 'new',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-14
    | فشل رفع المرفق + Rollback
    |--------------------------------------------------------------------------
    */

    

    /*
    |--------------------------------------------------------------------------
    | TS-15
    | مستخدم غير مسجل الدخول
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_15_guest_cannot_create_complaint(): void
    {
        $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        /*
         * هنا لا نستخدم withoutMiddleware()
         * لأننا نريد اختبار Authentication.
         */
        $response = $this->postJson(
            '/api/store',
            $payload
        );

        $response->assertStatus(401);

        $this->assertDatabaseCount('complaints', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | TS-16
    | ربط Complaint Type بالـ Sector
    |--------------------------------------------------------------------------
    */

    #[Test]
    public function TS_16_logistics_complaint_is_linked_to_logistics_sector(): void
    {
        $user = $this->createStudent();

        $sector = $this->createLogisticsSector();

        $complaintType = $this->createLogisticsComplaintType();

        $payload = $this->validPayload($complaintType);

        $response = $this->postStore($user, $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('complaints', [
            'user_id' => $user->id,
            'sector_id' => $sector->sector_id,
        ]);
    }
}
