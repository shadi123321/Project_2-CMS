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

class StudentController extends Controller
{
  //  show
  //  showComplaint 
   // profile
   // addAttachment
   // myComplaints
   // myComplaintAtt
   // store
   // complaintsStatusCount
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
}
