<?php

namespace App\Http\Controllers;

   use Illuminate\Http\Request;
   use App\Models\Complaint;
   use App\Models\Sector;
   use App\Models\ComplaintType;
   use App\Http\Requests\AddAttachmentRequest;
   use App\Http\Requests\StoreRequest;
   use App\Services\AddAttachmentService;
   use App\Models\ComplaintAttachment;
   use Illuminate\Support\Facades\DB;
   use Illuminate\Support\Facades\Validator;
   use Illuminate\Support\Facades\Cache; // ✅ جديد — لازمة لتخزين/تفريغ كاش الشكاوى

 
class StudentController extends Controller
{
    protected $attachmentService;
 
    public function __construct(AddAttachmentService $attachmentService)
    {
        $this->attachmentService = $attachmentService;
    }
  //  show
  //  showComplaint 
   // profile
   // addAttachment
   // myComplaints
   // myComplaintAtt
   // store
   // complaintsStatusCount
   //untodate 5 complaints
     public function complaintsStatusCount()//done
 {
            $user =auth('api')->user();  //current user jwt

    $data = Complaint::selectRaw('status, COUNT(*) as total')
        ->where('user_id', $user->id)
        ->groupBy('status')
        ->get();

    return response()->json([
        'status' => true,
        'data' => $data
    ]);
}

public function store(StoreRequest $request)
{
    //validated by Form Request
     $validated = $request->validated();
    try {
         // Map Complaint Type → Sector
         $complaintType = ComplaintType::find($validated['complaint_type_id']);

        $typeToSectorMap = [
            'Logistics'      => 'Logistics Department',
            'Educational'    => 'Educational Department',
            'Administrative' => 'Administration Department',
        ];

        $sectorId = null;

        if ($complaintType && isset($typeToSectorMap[$complaintType->name])) {
            $sector = Sector::where('name', $typeToSectorMap[$complaintType->name])->first();
            if ($sector) {
                $sectorId = $sector->sector_id;
            }
        }

        if (!$sectorId) {
            return response()->json([
                'status'  => false,
                'message' => 'No sector linked to this complaint type.',
            ], 422);
        }
        DB::beginTransaction();
         // Create Complaint
         $complaint = Complaint::create([
            'user_id'          => auth('api')->id(),
            'is_anonymous'     => $request->boolean('is_anonymous'),
            'reference_number' => 'CMP-' . fake()->unique()->numerify('#####'),
            'title'            => $validated['title'],
            'complaint_type_id'=> $validated['complaint_type_id'],
            'sector_id'        => $sectorId,
            'description'      => $validated['description'],
            'location'         => $request->input('location'),
            'status'           => 'new',
        ]);

         // Attachments by attachmentService.upload()
         if ($request->hasFile('attachments')) {
            $this->attachmentService->upload($complaint, $request->file('attachments'));
        }

        DB::commit();

        /*
        |--------------------------------------------------------------------------
        | ✅ جديد — Cache Invalidation
        |--------------------------------------------------------------------------
        | شكوى جديدة انضافت لهاد الطالب، فلازم قائمته المخزّنة بالكاش
        | (myComplaints) تصير قديمة وتتحذف، حتى أول طلب جاي يرجع يجيب
        | القائمة الحقيقية من قاعدة البيانات (وفيها الشكوى الجديدة)
        | ويخزّنها من جديد. آخر مفتاحين (latest5, status_count) منفرّغهم
        | استباقياً حتى لو مش مخزّنين بالكاش هلق — تفريغ مفتاح غير موجود
        | ما بيعمل أي خطأ، وبيخليهم جاهزين لو انكاشوا لاحقاً.
        */
        $userId = auth('api')->id();
        Cache::forget("user:{$userId}:complaints");
        Cache::forget("user:{$userId}:complaints:latest5");
        Cache::forget("user:{$userId}:complaints:status_count");

         // Response
         return response()->json([
            'status'  => true,
            'message' => 'Complaint submitted successfully',
            'data'    => [
                'id'               => $complaint->id,
                'reference_number' => $complaint->reference_number,
                'title'            => $complaint->title,
                'status'           => $complaint->status,
                'is_anonymous'     => $complaint->is_anonymous,
                'attachments'      => $complaint->fresh()->attachments,
            ]
        ], 201);

    } catch (\Exception $e) {
        DB::rollBack();

        return response()->json([
            'status'  => false,
            'message' => 'Failed to submit complaint',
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

/*
|--------------------------------------------------------------------------
| ✅ جديد — myComplaints بالكاش
|--------------------------------------------------------------------------
| بما إنه هاد أكتر endpoint بينضرب من التطبيق (الطالب بيفتحه كل ما يدخل
| على "شكاواي")، تخزينه بالكاش 10 دقايق بيوفّر ضرب قاعدة البيانات (join
| مع complaintType + map) في كل مرة. المفتاح مخصوص لكل طالب لحاله
| (user:{id}:complaints) فما في أي احتمال يشوف طالب بيانات طالب تاني.
*/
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

          $cacheKey = "user:{$user->id}:complaints";

          $complaints = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($user) {

              return Complaint::with('complaintType')
                   ->where('user_id', $user->id)
                 ->get()
                ->map(function ($complaint) {
                    return [
                        'id'               => $complaint->id,
                        'reference_number' => $complaint->reference_number,
                        'title'=>$complaint->title,

                        'status'           => $complaint->status,
                         'complaint_type'   => $complaint->complaintType->name ?? null,
                         'created_at'=>$complaint->created_at
                    ];
                });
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

/*
|--------------------------------------------------------------------------
| ✅ جديد + مُصلَّح — show بالكاش + تحقق الملكية
|--------------------------------------------------------------------------
| إصلاحين مهمين على الكود الأصلي:
| 1) ⚠️ أمان — الكود الأصلي ما كان يتحقق إطلاقاً إنه الشكوى تبعت الطالب
|    نفسه! أي طالب مسجّل دخول كان يقدر يشوف تفاصيل أي شكوى (حتى لطالب
|    تاني) بس بتغيير الرقم بالرابط /show/{id}. أضفنا تحقق الملكية قبل
|    أي إرجاع بيانات — بيرجع 403 لو الشكوى مش تبعو، و404 لو غير موجودة.
| 2) الكاش — مفتاحه complaint:{id}:detail. بما إنه التحقق من الملكية
|    صار على الكائن $complaint نفسه (مش قبل ما نجيبه)، القيمة المخزّنة
|    بالكاش نفسها صحيحة لأي طالب يطلبها لاحقاً — لأنه ببساطة محدا غير
|    صاحبها بيوصل لمرحلة القراءة أصلاً (بيتوقف عند التحقق قبلها).
*/
public function show($id) //done (add title )
{
    try {
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Sorry, the user is not authorized to access.',
            ], 401);
        }

        $cacheKey = "complaint:{$id}:detail";

        $complaint = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($id) {

            return Complaint::with([
                'user',
                'complaintType',
                'histories' => function ($query) {
                    $query->orderBy('changed_at', 'asc');
                }
            ])->findOrFail($id);
        });

        // ⚠️ تحقق الملكية — بعد الجلب (من الكاش أو من DB، ما فرق)،
        // قبل أي إرجاع بيانات للمستخدم
        if ($complaint->user_id !== $user->id) {
            return response()->json([
                'status'  => false,
                'message' => 'You are not authorized to view this complaint.',
            ], 403);
        }

        return response()->json([
            'status' => true,
            'data' => [
                'id' => $complaint->id,
                'reference_number' => $complaint->reference_number,
                'title' => $complaint->title,
                'complaint_type' => $complaint->complaintType->name ?? null,
                'description' => $complaint->description,
                'status' => $complaint->status,
                'histories' => $complaint->histories,
            ]
        ]);

    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
        return response()->json([
            'status'  => false,
            'message' => 'Complaint not found.',
        ], 404);
    } catch (\Exception $e) {
        return response()->json([
            'status'  => false,
            'message' => 'An error occurred while fetching the complaint.',
            'error'   => $e->getMessage()
        ], 500);
    }
}
public function addAttachment(AddAttachmentRequest $request)
    {
        try {
            //retrieve complain and verify by AddAttachmentRequest.validated()
            $complaint = Complaint::findOrFail($request->validated('complaint_id'));

             //use attachmentService.upload()to send the attachment
            $updatedComplaint = $this->attachmentService->upload($complaint, $request->file('attachments'));

            return response()->json([
                'status'  => true,
                'message' => 'Attachments added successfully.',
                'data'    => $updatedComplaint
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Failed to upload attachments.',
                'error'   => $e->getMessage()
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
                'university_id' => $user->university_id,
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
public function Latest5Complains()
{
    try {
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Sorry, the user is not authorized to access.',
            ], 401);
        }

        $complaints = Complaint::with('complaintType')
            ->where('user_id', $user->id)
            ->latest()               // ORDER BY created_at DESC
            ->take(5)                // إرجاع آخر 5 فقط
            ->get()
            ->map(function ($complaint) {
                return [
                    'id'               => $complaint->id,
                    'title'            =>$complaint->title,
                    'reference_number' => $complaint->reference_number,
                    'status'           => $complaint->status,
                    'complaint_type'   => $complaint->complaintType->name ?? null,
                    'created_at'       => $complaint->created_at,
                ];
            });

        return response()->json([
            'status'  => true,
            'message' => 'Your latest complaints have been successfully retrieved.',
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
 public function updateFcmToken(Request $request)
    {
        // 1. التحقق من صحة التوكن
        $validator = Validator::make($request->all(), [
            'fcm_token' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        // 2. جلب المستخدم المسجل حالياً (باستخدام JWT أو Sanctum)
         $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated. Please login first.'
            ], 401);
        }

        
        // 4. تحديث التوكن
        $user->fcm_token = $request->fcm_token;
        $user->save();

        // 5. إرجاع استجابة نجاح
        return response()->json([
            'status' => true,
            'message' => 'FCM token updated successfully.',
            'data' => [
                'fcm_token' => $user->fcm_token
            ]
        ], 200);
    }

    
}
