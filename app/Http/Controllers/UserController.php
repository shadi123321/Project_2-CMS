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
