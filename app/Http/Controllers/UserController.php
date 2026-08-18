<?php

namespace App\Http\Controllers;

/*
|==========================================================================
| UserController — Endpoints مشتركة بين Admin و Employee و Manager
|==========================================================================
|
| complaints()          → UC-19: قائمة كل الشكاوى  [admin + manager]
| showComplaint()       → UC-09: تفاصيل شكوى برقم المرجع  [admin + employee + manager]
| indexByEntity()       → UC-12: شكاوى قطاع الموظف  [employee]
| changeStatus()        → UC-13/17/18: تغيير الحالة  [admin + employee]
| EmployeeAddNote()     → UC-14: إضافة ملاحظة إدارية  [employee]
| forwardedComplaints() → UC-20: قائمة الشكاوى المصعّدة فقط  [manager]
| managerDecision()     → UC-20: القرار النهائي (إنجاز / إرجاع للموظف)  [manager]
| notifyEmployee()      → إرسال إشعار مباشر لموظف محدد  [manager]
| addPriority()         → تحديد أولوية الشكوى  [employee]
| notifyStudent()       → إرسال إشعار يدوي للطالب صاحب الشكوى  [employee]
| lockComplaint()       → قفل الشكوى عند فتحها للعرض  [employee]
| renewLock()           → تجديد القفل (heartbeat)  [employee]
| releaseLock()         → فك القفل صريحاً (إلغاء بدون إجراء)  [employee]
| transferToColleague() → تحويل الشكوى لزميل بنفس القسم  [employee]
|
|==========================================================================
*/

use App\Http\Requests\ChangeComplaintStatusRequest;
use App\Http\Requests\ManagerDecisionRequest;
use App\Http\Requests\StoreComplaintNoteRequest;
use App\Models\Complaint;
use App\Models\ComplaintStatusHistory;
use App\Models\User;
use App\Services\ComplaintService;
use App\Services\ComplaintNotificationService;


use App\Services\ComplaintLockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    private $statusService;
    private $lockService;
   private $NotificationService;

    public function __construct(ComplaintService $statusService, ComplaintLockService $lockService,ComplaintNotificationService $NotificationService)
    {
        $this->statusService = $statusService;
        $this->lockService = $lockService;
                $this->NotificationService = $NotificationService;

    }

    // ──────────────────────────────────────────────
    // إعطاء أولوية للشكوى — خاص بالموظف
    // PUT /setPriority
    // Body: { reference_number, priority: low|normal|high|urgent }
    // React: ComplaintDetail.jsx — قائمة منسدلة "Priority"
    // ──────────────────────────────────────────────
    public function setPriority(Request $request)
    {
        $request->validate([
            'reference_number' => 'required|exists:complaints,reference_number',
            'priority'         => 'required|in:low,normal,high,urgent',
        ]);

        $complaint = Complaint::where('reference_number', $request->reference_number)->firstOrFail();

        // ✅ إصلاح ثغرة عزل القسم
        $actor = Auth::user();
        if ($actor->hasRole('employee') && !$actor->hasRole('admin') && !$actor->hasRole('manager')) {
            if ($complaint->sector_id !== $actor->sector_id) {
                abort(403, 'You are not authorized to act on complaints outside your sector.');
            }
        }

        // ✅ جديد — الأولوية تُعطى فقط للشكوى بحالة "new" (لسا بدورها،
        // ما أخذها حدا بعد). أي حالة تانية (processing/forwarded/rejected/
        // resolved) يعني الشكوى أخذت دورها بالطابور فعلياً، فتغيير
        // أولويتها بعد هذي النقطة ماله معنى منطقي — رفضتها صريحاً بدل
        // ما تُنفَّذ بصمت وتضلّل الموظف.
        if ($complaint->status !== 'new') {
            return response()->json([
                'status'  => false,
                'message' => "Priority can only be set on new complaints. This complaint is already '{$complaint->status}' and has taken its place in the queue.",
            ], 422);
        }

        $complaint->priority = $request->priority;
        $complaint->save();

        return response()->json([
            'status'   => true,
            'message'  => 'Priority updated successfully',
            'complain' => $complaint,
        ]);
    }

    // ⛔ notifyStudent أُزيل بالكامل — كان يرسل إشعاراً يدوياً مباشراً للطالب،
    // سيُستبدل بنظام إشعارات حقيقي عبر Firebase لاحقاً

    // ──────────────────────────────────────────────
    // قفل الشكوى عند فتحها للعرض — خاص بالموظف
    // PUT /lockComplaint
    // Body: { reference_number }
    // React: ComplaintDetail.jsx — يُستدعى تلقائياً عند فتح الصفحة/المودال
    // ──────────────────────────────────────────────
    public function lockComplaint(Request $request)
    {
        $request->validate(['reference_number' => 'required|exists:complaints,reference_number']);

        $employee = Auth::user();
        $complaint = Complaint::where('reference_number', $request->reference_number)->firstOrFail();

        // ✅ نفس فحص عزل القسم — لا يقفل موظف شكوى خارج قسمه أصلاً
        if ($employee->hasRole('employee') && !$employee->hasRole('admin') && !$employee->hasRole('manager')) {
            if ($complaint->sector_id !== $employee->sector_id) {
                abort(403, 'You are not authorized to view complaints outside your sector.');
            }
        }

        try {
            $locked = $this->lockService->acquireLock($request->reference_number, $employee->id);
            return response()->json([
                'status'    => true,
                'message'   => 'Complaint locked successfully.',
                'complaint' => $locked,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 423); // 423 Locked
        }
    }

    // ──────────────────────────────────────────────
    // تجديد القفل (Heartbeat) — يحافظ على القفل بينما الموظف لا يزال يعمل
    // PUT /renewLock
    // Body: { reference_number }
    // ──────────────────────────────────────────────
    public function renewLock(Request $request)
    {
        $request->validate(['reference_number' => 'required|exists:complaints,reference_number']);

        try {
            $this->lockService->renewLock($request->reference_number, Auth::id());
            return response()->json(['status' => true, 'message' => 'Lock renewed.']);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 423);
        }
    }

    // ──────────────────────────────────────────────
    // فك القفل صريحاً (مثلاً: الموظف أغلق الصفحة بدون اتخاذ أي إجراء)
    // PUT /releaseLock
    // Body: { reference_number }
    // ──────────────────────────────────────────────
    public function releaseLock(Request $request)
    {
        $request->validate(['reference_number' => 'required|exists:complaints,reference_number']);

        try {
            $this->lockService->releaseLock($request->reference_number, Auth::id());
            return response()->json(['status' => true, 'message' => 'Lock released.']);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 423);
        }
    }

    // ──────────────────────────────────────────────
    // تحويل الشكوى لزميل بنفس القسم — يفك القفل ويعيدها لحالة "جديدة"
    // (new) لتظهر للجميع بالقائمة العامة للقسم من جديد
    // PUT /transferToColleague
    // Body: { reference_number, colleague_id }
    // React: ComplaintDetail.jsx — قائمة منسدلة بزملاء نفس القسم
    // ──────────────────────────────────────────────
    public function transferToColleague(Request $request)
    {
        $request->validate([
            'reference_number' => 'required|exists:complaints,reference_number',
            'colleague_id'      => 'required|exists:users,id',
        ]);

        $employee = Auth::user();
        $complaint = Complaint::where('reference_number', $request->reference_number)->firstOrFail();

        if ($complaint->sector_id !== $employee->sector_id) {
            abort(403, 'You are not authorized to act on complaints outside your sector.');
        }

        // ✅ جديد — منع الموظف من تحويل الشكوى لنفسه. الفحص مباشرة على
        // قيمة الـ request (قبل استعلام الزميل بالأسفل)، حتى يشتغل بثقة
        // 100% بغض النظر عن نتيجة ذلك الاستعلام
        if ((int) $request->colleague_id === (int) $employee->id) {
            return response()->json([
                'status'  => false,
                'message' => 'You cannot transfer the complaint to yourself.',
            ], 422);
        }

        // ✅ جديد — لازم الموظف يملك قفل الشكوى فعلياً قبل ما يقدر يحوّلها،
        // وإلا أي حد بالقسم كان يقدر يحوّل شكوى مو فاتحها أصلاً
        if ((int) $complaint->locked_by !== (int) $employee->id) {
            return response()->json([
                'status'  => false,
                'message' => 'You must own the complaint lock before transferring it.',
            ], 423);
        }

        $colleague = User::whereHas('roles', fn($q) => $q->where('name', 'employee'))
            ->where('sector_id', $employee->sector_id)
            ->find($request->colleague_id);

        if (!$colleague) {
            return response()->json([
                'status'  => false,
                'message' => 'Selected colleague is not a valid staff member in your sector.',
            ], 422);
        }

        try {
            // ⚠️ إصلاح جذري — كان يفكّ القفل بالكامل (locked_by = null)
            // ثم يرجّع الحالة new، يعني الشكوى ترجع "حرة" لأي موظف بالقسم
            // (حتى الموظف نفسه اللي حوّلها ممكن يفتحها ويقفلها لحاله من
            // جديد — يلغي الهدف الكامل من التحويل!). هلق: فكّ القفل الحالي
            // (تأكيد إنه هو مالكه)، وبعدها قفلها مباشرة للزميل الجديد
            // تحديداً — فمجرد ما يفتحها هو (أو حتى قبل ما يفتحها)، تكون
            // مقفولة له هو فقط، وأي حد تاني (بما فيه الموظف الأصلي اللي
            // حوّلها) يترفض بنفس رسالة القفل العادية لو حاول يفتحها.
            $this->lockService->releaseLock($request->reference_number, $employee->id);
            $this->lockService->acquireLock($request->reference_number, $colleague->id);
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], 423);
        }

        // ✅ الحالة ترجع لـ "new" (تظهر بتبويب New)، لكنها هلق مقفولة
        // مباشرة على الزميل المحدَّد تحديداً (شوف الفقرة فوق) — مو حرة
        // لأي موظف بالقسم كما كان سابقاً
        $complaint->status = 'new';
        $complaint->save();

        ComplaintStatusHistory::create([
            'complaint_id' => $complaint->id,
            'handled_by'   => $employee->id,
            'status'       => 'new',
            'note'         => "Transferred to colleague: {$colleague->name}",
            'changed_at'   => now(),
        ]);

        return response()->json([
            'status'  => true,
            'message' => "Complaint transferred to {$colleague->name} and returned to the sector queue.",
        ]);
    }

    // ──────────────────────────────────────────────
    // قائمة زملاء الموظف بنفس القسم — لتعبية القائمة المنسدلة عند التحويل
    // GET /myColleagues
    // ──────────────────────────────────────────────
    public function myColleagues()
    {
        $employee = Auth::user();

        $colleagues = User::whereHas('roles', fn($q) => $q->where('name', 'employee'))
            ->where('sector_id', $employee->sector_id)
            ->where('id', '!=', $employee->id)
            ->select('id', 'name', 'email')
            ->get();

        return response()->json([
            'status'     => true,
            'colleagues' => $colleagues,
        ]);
    }


    public function complaints(Request $request)
    {
        $query = Complaint::with(['complaintType', 'user']);

        // ✅ فلتر اختياري بالحالة — لا يكسر أي استدعاء قديم بدون status
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $complaints = $query->orderByDesc('created_at')->paginate(10);

        // ✅ جديد — نوع الشكوى + بروفايل الطالب (يُخفى تلقائياً لو الشكوى
        // مقدَّمة كمجهول الهوية من الموبايل؛ الواجهة تعرض "Anonymous" بدلاً
        // من زر البروفايل بهاي الحالة)
        $complaints->getCollection()->transform(function ($complaint) {
            $complaint->complaint_type_name = $complaint->complaintType->name ?? null;
            $complaint->student_name        = $complaint->is_anonymous ? null : $complaint->user?->name;
            $complaint->student_email       = $complaint->is_anonymous ? null : $complaint->user?->email;
            return $complaint;
        });

        return response()->json([
            'status'     => true,
            'complaints' => $complaints,
        ]);
    }

    // ──────────────────────────────────────────────
    // نائب العميد (Manager) — UC-20: قائمة الشكاوى المصعّدة فقط
    // GET /manager/complaints?page=N
    // React: ManagerComplaintsPage.jsx
    // الـ Manager لا يتعامل مع الشكاوى العادية — هذا الـ endpoint
    // مقفول دائماً على status = forwarded، بصرف النظر عن أي مدخل آخر.
    // ──────────────────────────────────────────────
    public function forwardedComplaints()
    {
        $complaints = Complaint::where('status', 'forwarded')
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'status'     => true,
            'complaints' => $complaints,
        ]);
    }

    // ──────────────────────────────────────────────
    // نائب العميد (Manager) — القرار النهائي على شكوى مصعّدة
    // PUT /manager/decision
    // Body: { reference_number, decision: 'resolved'|'return_to_employee', note }
    // React: ManagerComplaintsPage.jsx — مودال "تفاصيل الشكوى" / القرار النهائي
    // ──────────────────────────────────────────────
    public function managerDecision(ManagerDecisionRequest $request)
    {
        try {
            $complain = $this->statusService->managerDecision(
                $request->validated()
            );

            return response()->json([
                'status'   => true,
                'message'  => 'Decision recorded successfully',
                'complain' => $complain,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    // ⛔ notifyEmployee أُزيل بالكامل — كان يرسل إشعاراً يدوياً مباشراً
    // من نائب العميد لموظف، سيُستبدل بنظام إشعارات حقيقي عبر Firebase لاحقاً

    // ──────────────────────────────────────────────
    // UC-09 — تفاصيل شكوى برقم المرجع + تاريخ الحالات
    // GET /showComplaint/{reference_number}
    // React: ComplaintDetail.jsx — [admin + employee]
    // ──────────────────────────────────────────────
    public function showComplaint($reference_number)
    {
        $complain = Complaint::where('reference_number', trim($reference_number))
            ->with([
                // ✅ eager load الـ handler مع كل سجل تاريخ
                'histories' => fn($q) => $q
                    ->with('handler')
                    ->orderBy('changed_at', 'asc'),
                // ✅ جديد — بروفايل الطالب صاحب الشكوى (لعرضه مباشرة بصفحة
                // التفاصيل بدل الاعتماد على زر منفصل)
                'user',
                // ✅ جديد — مرفقات الشكوى (صور/PDF) لعرضها بصفحة التفاصيل
                'attachments',
            ])
            ->firstOrFail();

        // ✅ إصلاح ثغرة عزل القسم: كان أي موظف يقدر يشوف تفاصيل أي شكوى
        // (حتى بقسم آخر) بمجرد معرفة رقمها المرجعي، لأن هذا الـ endpoint
        // لم يكن يفحص القسم إطلاقاً. الآن: إذا كان المستدعي "موظف" فقط
        // (وليس admin أو manager)، يُمنع من رؤية شكوى خارج قسمه تماماً.
        $actor = auth()->user();

        if ($actor && $actor->hasRole('employee') && !$actor->hasRole('admin') && !$actor->hasRole('manager')) {
            if ($complain->sector_id !== $actor->sector_id) {
                abort(403, 'You are not authorized to view complaints outside your sector.');
            }
        }

        // ✅ Concurrency Control: فتح تفاصيل الشكوى = محاولة قفلها تلقائياً
        // (فقط للموظف العادي؛ admin/manager يستعرضون بدون قفل لأنهم لا يعملون
        // ضمن طابور القسم التنافسي)
        $lockInfo = ['locked' => false, 'locked_by_name' => null, 'is_locked_by_me' => false];

        if ($actor && $actor->hasRole('employee') && !$actor->hasRole('admin') && !$actor->hasRole('manager')) {
            try {
                $locked = $this->lockService->acquireLock($complain->reference_number, $actor->id);
                $lockInfo = [
                    'locked'          => true,
                    'locked_by_name'  => $locked->lockedByUser?->name,
                    'is_locked_by_me' => $locked->locked_by === $actor->id,
                ];
                $complain = $locked->load([
                    'histories' => fn($q) => $q->with('handler')->orderBy('changed_at', 'asc'),
                    'user',
                    'attachments',
                ]);
            } catch (\Exception $e) {
                // مقفولة لموظف آخر — نعرض التفاصيل كقراءة فقط بدون قفلها، مع تنبيه واضح
                $complain->refresh();
                $lockInfo = [
                    'locked'          => true,
                    'locked_by_name'  => $complain->lockedByUser?->name,
                    'is_locked_by_me' => false,
                    'lock_message'    => $e->getMessage(),
                ];
            }
        }

        $histories = $complain->histories->map(function ($history) {
            return [
                'status'     => $history->status,
                'note'       => $history->note,
                'changed_at' => $history->changed_at,
                'handled_by' => [
                    'id'       => $history->handled_by,
                    // ✅ استخدم العلاقة handler بدل User::find
                    'employee' => $history->handler?->name ?? 'System',
                ],
            ];
        });

        return response()->json([
            'status'   => true,
            'lock'     => $lockInfo,
            'complain' => [
                'reference_number' => $complain->reference_number,
                'status'           => $complain->status,
                'description'      => $complain->description ?? null,
                'location'         => $complain->location ?? null,
                'histories'        => $histories,
                // ✅ جديد — بروفايل الطالب صاحب الشكوى، يُخفى تلقائياً لو
                // مجهول الهوية (نفس منطق indexByEntity بالضبط)
                'is_anonymous'           => (bool) $complain->is_anonymous,
                'student_name'           => $complain->is_anonymous ? null : $complain->user?->name,
                'student_email'          => $complain->is_anonymous ? null : $complain->user?->email,
                'student_academic_year'  => $complain->is_anonymous ? null : $complain->user?->academic_year,
                'student_specialization' => $complain->is_anonymous ? null : $complain->user?->specialization,
                // ✅ جديد — مرفقات الشكوى (صور/PDF) اللي بعتها الطالب.
                // ملاحظة: بعض السجلات (خصوصاً المولّدة عبر الـ Seeder
                // للتجربة) ممكن يكون file_path فيها رابط كامل جاهز أصلاً
                // بدل مسار محلي — الفحص تحت يتعامل مع الحالتين بأمان
                // بدون ما يكسر الرابط.
                'attachments' => $complain->attachments->map(function ($a) {
                    $isFullUrl = str_starts_with($a->file_path ?? '', 'http://')
                        || str_starts_with($a->file_path ?? '', 'https://');

                    return [
                        'id'        => $a->id,
                        'file_name' => $a->file_name,
                        'file_type' => $a->file_type, // 'image' | 'document' | 'video'
                        'file_url'  => $isFullUrl ? $a->file_path : asset('storage/' . $a->file_path),
                    ];
                })->values(),
            ],
        ]);
    }

    // ──────────────────────────────────────────────
    // UC-12 — استعراض شكاوى قطاع الموظف (مع فلترة اختيارية بالنوع)
    // GET /indexByEntity?user={userId}&complaint_type_id={id}
    // React: EntityComplaintsPage.jsx
    // ──────────────────────────────────────────────
    public function indexByEntity(Request $request)
    {
        $userId = $request->query('user') ?? ($request->user()?->id);

        if (!$userId) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Unauthorized or User ID missing',
            ], 401);
        }

        $user = User::with('sector')->find($userId);

        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'message' => 'User not found',
            ], 404);
        }

       $query = Complaint::where('sector_id', $user->sector_id)
    ->with(['complaintType', 'lockedBy', 'user']);
        // ✅ جديد — "استعراض الشكاوي حسب النوع" (فلتر اختياري، لا يكسر الاستدعاء القديم)
        if ($request->filled('complaint_type_id')) {
            $query->where('complaint_type_id', $request->query('complaint_type_id'));
        }

        $complaints = $query->orderByDesc('created_at')->paginate(10);

        return response()->json([
            'status' => 'success',
            'name'   => $user->sector->name ?? 'القطاع المعين',
            'data'   => $complaints->through(function ($complaint) use ($user) {
                // ✅ إظهار حالة القفل بالقائمة (بدون الحاجة لفتح كل شكوى للتأكد)،
                // مع فك القفل تلقائياً إن انتهت صلاحيته (5 دقائق)
                $this->lockService->expireIfStale($complaint);

                return [
                    // ✅ إصلاح: complaint_id لم يكن عمود فعلي على الموديل — الـ PK الحقيقي هو id
                    'complaint_id'      => $complaint->id,
                    'reference_number'  => $complaint->reference_number,
                    'title'             => $complaint->title ?? null,
                    'description'       => $complaint->description ?? null,
                    // ✅ إصلاح: status لم يكن مُرسَلاً إطلاقاً، فكانت واجهة الموظف
                    // عاجزة عن تمييز "الجديدة" عن "قيد المعالجة" كما يصف UC-04 بالـ SRS
                    'status'            => $complaint->status,
                    // ✅ جديد — لإظهار النوع والأولوية بجدول الموظف
                    'complaint_type'    => $complaint->complaintType?->name,
                    'complaint_type_id' => $complaint->complaint_type_id,
                    'priority'          => $complaint->priority ?? 'normal',
                    'government_entity' => $user->sector->name ?? null,
                    'created_at'        => $complaint->created_at,
                    // ✅ جديد — بروفايل الطالب صاحب الشكوى (زر "Student" بالواجهة،
                    // بدل عرض عمود اسم/إيميل بكل صف لتوفير مساحة الجدول)
                    // ⚠️ إصلاح — كانت ترجع الاسم/الإيميل دائماً بصرف النظر
                    // عن is_anonymous، يعني شكوى "مجهول الهوية" من الموبايل
                    // كانت تكشف هوية الطالب فعلياً للموظف رغم اختياره صراحة
                    // إخفاءها. هلق تُخفى تلقائياً لو is_anonymous = true
                    'is_anonymous'      => (bool) $complaint->is_anonymous,
                    'student_name'      => $complaint->is_anonymous ? null : $complaint->user?->name,
                    'student_email'     => $complaint->is_anonymous ? null : $complaint->user?->email,
                    // ✅ جديد — الاختصاص والسنة الدراسية بنفس بطاقة البروفايل
                    'student_academic_year'  => $complaint->is_anonymous ? null : $complaint->user?->academic_year,
                    'student_specialization' => $complaint->is_anonymous ? null : $complaint->user?->specialization,
                    // ✅ جديد — Concurrency Control
                    'locked_by'         => $complaint->locked_by,
                    'locked_by_name'    => $complaint->lockedByUser?->name,
                    'is_locked_by_me'   => $complaint->locked_by === $user->id,
                ];
            }),
        ]);
    }

    // ──────────────────────────────────────────────
    // UC-13 / UC-17 / UC-18 — تغيير حالة الشكوى
    // PUT /changeStatus
    // React: ComplaintDetail.jsx + ComplaintsPage.jsx
    // ──────────────────────────────────────────────
    public function changeStatus(ChangeComplaintStatusRequest $request)
    {
        try {
            $complain = $this->statusService->changeStatus(
                $request->validated()
            );

            return response()->json([
                'status'   => true,
                'message'  => 'Status changed successfully',
                'complain' => $complain,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    // ──────────────────────────────────────────────
    // UC-14 — إضافة ملاحظة إدارية
    // POST /EmployeeAddNote
    // React: ComplaintDetail.jsx — زر "Add Note"
    // Body: { reference_number, note }
    // ──────────────────────────────────────────────
    public function EmployeeAddNote(StoreComplaintNoteRequest $request)
    {
        $employee = Auth::user();

        $complaint = Complaint::where(
            'reference_number',
            $request->reference_number
        )->firstOrFail();

        // ✅ إصلاح ثغرة عزل القسم: نفس الفحص المطبَّق على showComplaint/changeStatus
        if ($employee->hasRole('employee') && !$employee->hasRole('admin') && !$employee->hasRole('manager')) {
            if ($complaint->sector_id !== $employee->sector_id) {
                abort(403, 'You are not authorized to act on complaints outside your sector.');
            }
        }

        $history = ComplaintStatusHistory::create([
            // ✅ إصلاح: complaint_id لم يكن عمود فعلي على الموديل وكان يُرسل null،
            // وهذا يكسر الـ foreign key constraint على complaint_status_histories.complaint_id
            'complaint_id' => $complaint->id,
            'handled_by'   => $employee->id,
            'status'       => $complaint->status,  // ✅ حفظ الحالة الحالية مع الملاحظة
            'note'         => $request->note,
            'changed_at'   => now(),
        ]);
$this->NotificationService->sendNoteAddedNotification($complaint);
        return response()->json([
            'status'     => true,
            'message'    => 'Note added successfully',
            'handled_by' => 'Employee: ' . $employee->name,
            'data'       => $history->note,
        ], 201);
    }
}
