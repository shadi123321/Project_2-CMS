<?php

namespace App\Http\Controllers;
use Carbon\Carbon;
 use App\Http\Requests\StoreComplaintNoteRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use App\Models\Complaint;
use App\Models\Sector;
use App\Models\ComplaintType;
use Illuminate\Support\Str; 


use App\Notifications\ComplaintStatusUpdated;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use GuzzleHttp\Promise\Create;
use App\Services\ComplaintService;

use App\Http\Requests\ChangeComplaintStatusRequest;
class UserController extends Controller
{
     private $statusService;

    public function __construct(ComplaintService $statusService)
    {
        $this->statusService = $statusService;
    }

    
   
  public function complaintsStatusCount()//done
 {
            $user =auth('api')->user();  // المستخدم الحالي عبر JWT

    $data = Complaint::selectRaw('status, COUNT(*) as total')
        ->where('user_id', $user->id)
        ->groupBy('status')
        ->get();

    return response()->json([
        'status' => true,
        'data' => $data
    ]);
}
public function store(Request $request)//done
{
    // 1. التثبت من البيانات القادمة من الواجهة فقط
    $validated = $request->validate([
        'title'             => 'required|string|max:255',
        'complaint_type_id' => 'required|exists:complaint_types,id',
        'description'       => 'required|string',
        'attachments'       => 'nullable|array|max:5',
        'attachments.*'     => 'file|mimes:png,jpg,jpeg,pdf,docx|max:5120', 
    ]);

    // 2. منطق ربط القطاع تلقائياً (Mapping)
    $complaintType = ComplaintType::find($request->complaint_type_id);
    
    $typeToSectorMap = [
        'Logistics'      => 'Logistics Department',
        'Educational'    => 'Educational Department',
        'Administrative' => 'Administration Department',
    ];

    $sectorId = null;

    if ($complaintType && isset($typeToSectorMap[$complaintType->name])) {
        $sector = Sector::where('name', $typeToSectorMap[$complaintType->name])->first();
        if ($sector) {
            $sectorId = $sector->sector_id; // تأكد إذا كانت الحقل اسمه id أو sector_id في جدول القطاعات
        }
    }

    if (!$sectorId) {
        return response()->json([
            'status'  => false,
            'message' => 'Sorry, the selected complaint type is currently not linked to any sector.',
        ], 422);
    }

    try {
        DB::beginTransaction();

        // 3. إنشاء الشكوى وحفظ الـ sector_id المستنتج تلقائياً
        $complaint = Complaint::create([
            'user_id'           => auth('api')->user()->id,
            'reference_number'  => 'CMP-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
            'title'             => $validated['title'],
            'complaint_type_id' => $validated['complaint_type_id'],
            'sector_id'         => $sectorId, // هنا يتم الحفظ الآلي
            'description'       => $validated['description'],
            'location'          => $request->input('location'), // اختياري في حال وجوده خفية
            'status'            => 'new',
        ]);

        // 4. رفع ومعالجة المرفقات
        if ($request->hasFile('attachments')) {
            foreach ($request->file('attachments') as $file) {
                $fileName = time() . '_' . Str::random(6) . '_' . $file->getClientOriginalName();
                $filePath = $file->storeAs('complaints/attachments', $fileName, 'public');
                $mime = $file->getClientMimeType();

                $attachmentType = str_contains($mime, 'image') ? 'image' : (str_contains($mime, 'video') ? 'video' : 'document');

                ComplaintAttachment::create([
                    'complaint_id' => $complaint->id,
                    'file_path'    => $filePath,
                    'file_name'    => $file->getClientOriginalName(),
                    'file_type'    => $attachmentType,
                ]);
            }
        }

        DB::commit();

        return response()->json([
            'status'  => true,
            'message' => '"The complaint has been successfully submitted."',
            'data'    => $complaint->load('attachments')
        ], 201);

    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json([
            'status'  => false,
            'message' => 'Failed to submit the complaint, please try again.',
            'error'   => $e->getMessage()
        ], 500);
    }
}
public function myComplaintAtt(Request $request)//done
{
    // 1. التحقق من إرسال معرف الشكوى وصحته في قاعدة البيانات
    $request->validate([
        'complaint_id' => 'required|exists:complaints,id',
    ]);

    try {
        // 2. جلب المرفقات الخاصة بالشكوى المحددة
        // (مع التأكد من إضافة رابط الـ URL الكامل للملف لسهولة المعاينة في التطبيق)
        $attachments = ComplaintAttachment::where('complaint_id', $request->complaint_id)
            ->get()
            ->map(function ($attachment) {
                return [
                    'id'           => $attachment->id,
                    'complaint_id' => $attachment->complaint_id,
                    'file_name'    => $attachment->file_name,
                    'file_path'    => $attachment->file_path,
                    'file_type'    => $attachment->file_type,
                    'file_url'     => asset('storage/' . $attachment->file_path), // رابط مباشر للمعاينة والتحميل
                    'created_at'   => $attachment->created_at,
                ];
            });

        // 3. إرجاع المرفقات بنجاح
        return response()->json([
            'status'  => true,
            'message' => 'تم جلب مرفقات الشكوى بنجاح.',
            'data'    => $attachments
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => 'فشل في جلب المرفقات.',
            'error'   => $e->getMessage()
        ], 500);
    }
}

public function myComplaints()//done
{
 try {
         $user = auth('api')->user();

           if (!$user)
             {
            return response()->json([
                'status'  => false,
                'message' => 'Sorry, the user is not authorized to access.',
            ], 401);
           }

          $userId = $user->id;

          $complaints = Complaint::with('complaintType')
               ->where('user_id', $userId)
             ->get()
            ->map(function ($complaint) {
                return [
                    'id'               => $complaint->id,
                    'reference_number' => $complaint->reference_number,
                    'status'           => $complaint->status,
                     'complaint_type'   => $complaint->complaintType->name ?? null,
                ];
            });

         return response()->json([
            'status'  => true,
            'message' => 'Your complaints have been successfully retrieved.',
            'data'    => $complaints
        ], 200);

      } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => 'An error occurred while fetching the complaints list.',
            'error'   => $e->getMessage()
        ], 500);
     }
}

public function show($id) //done (add title )
{
    $complaint = Complaint::with([
        'user',
        'complaintType',
        'histories' => function ($query) {
            $query->orderBy('changed_at', 'asc');
        }
    ])->findOrFail($id);

    return response()->json([
    'status' => true,
    'data' => [
        'reference_number' => $complaint->reference_number,
                'title' => $complaint->title,
        'user_name' => $complaint->user->name,//without
        'complaint_type' => $complaint->complaintType->name,
        'description' => $complaint->description,
        'status' => $complaint->status,
        'histories' => $complaint->histories,
    ]
]);
}
public function addAttachment(Request $request)//done
{
    $validated = $request->validate([
        'complaint_id' => 'required|exists:complaints,id',
        'attachments' => 'required|array|min:1|max:5',
        'attachments.*' => 'file|mimes:png,jpg,jpeg,pdf,docx|max:5120',
    ]);

    try {

        $complaint = Complaint::findOrFail($validated['complaint_id']);

        foreach ($request->file('attachments') as $file) {

            $fileName = time() . '_' . Str::random(6) . '_' . $file->getClientOriginalName();

            $filePath = $file->storeAs(
                'complaints/attachments',
                $fileName,
                'public'
            );

            $mime = $file->getClientMimeType();

            $attachmentType = str_contains($mime, 'image')
                ? 'image'
                : (str_contains($mime, 'video')
                    ? 'video'
                    : 'document');

         $attachment = new ComplaintAttachment();

  $attachment->complaint_id = $complaint->id;
  $attachment->file_path    = $filePath;
  $attachment->file_name    = $file->getClientOriginalName();
  $attachment->file_type    = $attachmentType;

  $attachment->save();
        }

        return response()->json([
            'status' => true,
            'message' => 'Attachments added successfully.',
            'data' => $complaint->load('attachments')
        ]);

    } catch (\Exception $e) {

        return response()->json([
            'status' => false,
            'message' => 'Failed to upload attachments.',
            'error' => $e->getMessage()
        ], 500);
    }
}
public function profile()
{
    try {
        // 1. Get the authenticated user via token
        $user = auth('api')->user();

        // 2. Check if the user is authenticated and the token is valid
        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Unauthorized. User not found or session expired.'
            ], 401);
        }

        // 3. Return formatted user profile data
        return response()->json([
            'status'  => true,
            'message' => 'Profile data retrieved successfully.',
            'data'    => [
                'name'              => $user->name,
                'email'             => $user->email,
                'role'              => $user->getRoleNames()->first(),  // إرجاع أسماء الأدوار
                'created_at'        => $user->created_at ? $user->created_at->toDateTimeString() : null,
             ]
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => 'An unexpected error occurred while retrieving profile data.',
            'error'   => $e->getMessage()
        ], 500);
    }
}
///////////////////////////////////////

public function showComplaint(Request $request)
{
    // 1. التحقق من صحة وجود الـ reference_number في قاعدة البيانات
    $request->validate([
        'reference_number' => 'required|string|exists:complaints,reference_number',
    ]);

    try {
        // جلب قيمة الرقم المرجعي من الـ request
        $referenceNumber = $request->input('reference_number');

        // 2. جلب الشكوى مع الـ histories وبيانات الموظفين (handledBy) دفعة واحدة لقوة الأداء
        $complain = Complaint::where('reference_number', $referenceNumber)
            ->with([
                'histories' => function ($query) {
                    $query->orderBy('changed_at', 'asc');
                },
                'histories.handledBy' // علاقة الموظف في موديل التاريخ
            ])
            ->first();

        // 3. تنسيق بيانات الـ histories عبر الـ Mapping الاستباقي
        $histories = $complain->histories->map(function ($history) {
            return [
                'status'     => $history->status,
                'note'       => $history->note,
                'changed_at' => $history->changed_at,
                'handled_by' => [
                    'id'       => $history->handled_by,
                    'employee' => $history->handledBy->name ?? 'غير معروف', // جلب الاسم من العلاقة مباشرة
                ],
            ];
        });

        // 4. إرجاع النتيجة النهائية المنسقة
        return response()->json([
            'status'   => true,
            'message'  => 'تم جلب تفاصيل الشكوى بنجاح.',
            'complain' => [
                'reference_number' => $complain->reference_number,
                'status'           => $complain->status,
                'description'      => $complain->description,
                'location'         => $complain->location,
                'histories'        => $histories,
            ]
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => 'حدث خطأ غير متوقع أثناء معالجة الطلب.',
            'error'   => $e->getMessage()
        ], 500);
    }
}
    public function complaints()
    {
        $complaints = Complaint::paginate(20);

        return response()->json([
            'status' => true,
            'complaints' => $complaints
        ]);
    }

public function showComplaint2($reference_number)//Request $request)
{
    /*
    $request->validate([
        'reference_number' => 'required|exists:complaints,reference_number',
    ]);
 */
    // جلب الشكوى مع جميع السجلات المرتبطة
    $complain = Complaint::where('reference_number', $reference_number)
        ->with(['histories' => function($query) {
            $query->orderBy('changed_at', 'asc');
        }])
        ->firstOrFail();

    // إضافة اسم الموظف لكل سجل تاريخي
    $histories = $complain->histories->map(function($history) {
        $employee = User::find($history->handled_by);
        return [
            'status'     => $history->status,
            'note'       => $history->note,
            'changed_at' => $history->changed_at,
            'handled_by' => [
                'id'   => $history->handled_by,
                'employee' => $employee->name ?? 'Unknown',
            ],
        ];
    });

    return response()->json([
        'status'   => true,
        'complain' => [
            'reference_number' => $complain->reference_number,
            'status'           => $complain->status,
            'description'      => $complain->description ?? null,
            'location'         => $complain->location ?? null,
            'histories'        => $histories,
        ]
    ], 200);
}
public function indexByEntity(Request $request)
{
    $user = User::with('governmentEntity')->find($request->user);

    if (!$user) {
        return response()->json([
            'status' => 'error',
            'message' => 'User not found'
        ], 404);
    }

 
    $complaints = Complaint::with('governmentEntity')
        ->where('government_entity_id', $user->government_entity_id)
        ->orderByDesc('created_at')
        ->paginate(20);

    return response()->json([
        'status' => 'success',
        
             'name' => $user->governmentEntity->name ?? null,
        
        'data' => $complaints->through(function ($complaint) {
            return [
                'complaint_id' => $complaint->complaint_id,
                'title'        => $complaint->title ?? null,
                'description'  => $complaint->description ?? null,
                'government_entity' => $complaint->governmentEntity->name ?? null,
                'created_at'   => $complaint->created_at,
            ];
        })
    ]);
}



public function changeStatus(ChangeComplaintStatusRequest $request)
{
    try {
        $complain = $this->statusService->changeStatus(
            $request->validated()
        );

        return response()->json([
            'status'   => true,
            'message'  => "Status changed successfully",
            'complain' => $complain
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => $e->getMessage()
        ], 400);
    }
}

public function employeeComplaints()
{
    $user = auth()->user();



    $complaints = Complaint::where('government_entity_id', $user->government_entity_id)
        ->with('user')
        ->get();

    return response()->json($complaints);
}
public function updateStatus(Request $request, $reference)
{
    $request->validate([
        'status' => 'required|in:new,processing,resolved,rejected',
        'note' => 'nullable|string',
    ]);

    $complaint = Complaint::where('reference_number', $reference)->firstOrFail();

    $this->authorize('employeeEdit', $complaint);

    // تحديث الحالة
    $complaint->update(['status' => $request->status]);

    // إضافة سجل تاريخ
    ComplaintStatusHistory::create([
        'complaint_id' => $complaint->complaint_id,
        'handled_by' => auth()->id(),
        'status' => $request->status,
        'note' => $request->note,
    ]);

    // إرسال إشعار للمواطن (Placeholder)
    // Notification::send($complaint->user, new ComplaintStatusChanged($complaint));

    return response()->json(['message' => 'Complaint updated']);
}
public function getRole()
{
    $user = auth('api')->user();  // المستخدم الحالي عبر JWT

    if (!$user) {
        return response()->json([
            'message' => 'User not authenticated'
        ], 401);
    }

    return response()->json([
        'roles' => $user->getRoleNames()  // إرجاع أسماء الأدوار
    ]);
}

public function SubmitComplaint(Request $request)
{
    $user = auth('api')->user();  // المستخدم الحالي عبر JWT

    $request->validate([
        'type' => 'required|string',
        //add title 
        //remove government_entity_id
        //remove location
        //'attachments'=> 'nullable|array|max:5',    // تحديد الحد الأقصى 5 ملفات كما هو مكتوب في UI1.jpg (0/5)
  // تحديد الحد الأقصى 5 ملفات كما هو مكتوب في UI1.jpg (0/5)
          'government_entity_id' => 'required|exists:government_entities,entity_id',
        'location' => 'nullable|string',
        'description' => 'nullable|string',
        'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf,doc,docx,mp4,avi,mov|max:10240'
    ]);

    $reference = "CMP-" . uniqid();

    $complaint = Complaint::create([
        'reference_number' => $reference,
        'user_id' => $user->id, //
        'government_entity_id' => $request->government_entity_id,
        'type' => $request->type,
        'location' => $request->location,
        'description' => $request->description,
    ]);

    if ($request->hasFile('attachments')) {
        foreach ($request->file('attachments') as $file) {
            $path = $file->store('attachments', 'public');

            $mime = $file->getClientMimeType();

            if (str_contains($mime, 'image')) {
                $type = 'image';
            } elseif (str_contains($mime, 'video')) {
                $type = 'video';
            } else {
                $type = 'document';
            }

            $complaint->attachments()->create([
                'file_path' => $path,
                'type'      => $type,
            ]);
        }
    }

    return response()->json(['message' => 'Complaint submitted successfully']);
}
 


public function myComplaintsAtt($id)
{
    $userId = auth('api')->id();
    if (!$userId) {
        return response()->json(['message' => 'Unauthenticated'], 401);
    }

    $attachments = ComplaintAttachment::where('complaint_id', $id)->get();

    foreach($attachments as $attachment)
    {
        $attachment->file_path = Storage::url($attachment->file_path);
    }

    return response()->json([
        'attachments' => $attachments
    ]);
}



public function showAtt($id)
{
    $attachments = ComplaintAttachment::where('complaint_id', $id)->get();

    foreach ($attachments as $attachment) {
        $attachment->file_path = Storage::url($attachment->file_path);
    }

    return response()->json([
        'attachments' => $attachments
    ]);
}

public function addAttachment2(Request $request, $id)
{
    $request->validate([
        'attachments.*' => 'file|mimes:jpg,jpeg,png,pdf,doc,docx,mp4,avi,mov|max:10240'
    ]);

    $complaint = Complaint::where('complaint_id', $id)->firstOrFail();

    if ($request->hasFile('attachments')) {
        foreach ($request->file('attachments') as $file) {
            $path = $file->store('attachments', 'public');

            $mime = $file->getClientMimeType();

            if (str_contains($mime, 'image')) {
                $type = 'image';
            } elseif (str_contains($mime, 'video')) {
                $type = 'video';
            } else {
                $type = 'document';
            }

            $complaint->attachments()->create([
                'file_path' => $path,
                'type'      => $type,
            ]);
        }
    }

    return response()->json([
        'message'     => 'Attachments added successfully'
    ]);
}
public function EmployeeAddNote(StoreComplaintNoteRequest $request)
{
    $employee = Auth::user();

    // جلب الشكوى باستخدام reference_number
    $complaint = Complaint::where(
        'reference_number',
        $request->reference_number
    )->firstOrFail();

    // إضافة الملاحظة في جدول history
    $history = ComplaintStatusHistory::create([
        'complaint_id' => $complaint->complaint_id,
        'handled_by'   => $employee->id,
        'note'         => $request->note,
        'changed_at'   => now(),
    ]);

    return response()->json([
        'message' => 'Note added successfully',
      'handled_by'   => "Empolyee:".$employee->name,
        'data'    => $history->note,
    ], 201);
}



}
