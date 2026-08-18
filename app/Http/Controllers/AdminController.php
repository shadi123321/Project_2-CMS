<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Sector;
use App\Models\Complaint;
use App\Models\ComplaintStatusHistory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use PDF;

class AdminController extends Controller
{
    // ==========================================
    // 1️⃣ إنشاء موظف جديد
    // ==========================================
    public function storeEmployee(Request $request)
    {
        // دعم government_entity_id القادم من الـ React
        if ($request->has('government_entity_id') && !$request->has('sector_id')) {
            $request->merge(['sector_id' => $request->government_entity_id]);
        }

        $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => 'required|email|unique:users,email',
            'password'  => 'required|min:6',
            'sector_id' => 'required|exists:sectors,sector_id',
        ]);

        $user = User::create([
            'name'              => $request->name,
            'email'             => $request->email,
            'password'          => Hash::make($request->password),
            'sector_id'         => $request->sector_id,
        ]);

        // ⚠️ إصلاح جذري — نفس مشكلة storeUser: email_verified_at مو بـ
        // $fillable، فكان يُتجاهل بصمت جوّا create([...]) فوق
        $user->email_verified_at = now();
        $user->save();

        $user->assignRole('employee');

        // ✅ إصلاح حاسم: نفس مشكلة كاش Spatie الموجودة بـ SystemAdminController
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        Cache::forget("employees:sector:{$request->sector_id}");
        Cache::forget("employees:all");

        return response()->json([
            'status'   => true,
            'message'  => 'Employee created successfully.',
            'employee' => $user,
        ], 201);
    }

    // ==========================================
    // 2️⃣ جلب الموظفين
    // ==========================================
    public function indexEmployees(Request $request)
    {
        // دعم government_entity_id القادم من الـ React
        if ($request->has('government_entity_id') && !$request->has('sector_id')) {
            $request->merge(['sector_id' => $request->government_entity_id]);
        }

        $request->validate([
            'sector_id' => 'sometimes|nullable|exists:sectors,sector_id'
        ]);

        $sectorId = $request->sector_id;
        $cacheKey = $sectorId ? "employees:sector:$sectorId" : "employees:all";

        $employees = Cache::remember($cacheKey, 600, function () use ($sectorId) {
            $query = User::with('sector')
                ->whereHas('roles', fn($q) => $q->where('name', 'employee'));

            if ($sectorId) {
                $query->where('sector_id', $sectorId);
            }

            return $query->get()->map(function ($employee) {
                return [
                    'id'     => $employee->id,
                    'name'   => $employee->name,
                    'email'  => $employee->email,
                    'sector' => $employee->sector->name ?? 'غير محدد',
                    // أضف sector_id للـ React
                    'sector_id'            => $employee->sector_id,
                    'government_entity_id' => $employee->sector_id,
                ];
            });
        });

        return response()->json([
            'status'    => true,
            'employees' => $employees
        ]);
    }

    // ==========================================
    // 3️⃣ عرض موظف معين
    // ==========================================
    public function showEmployee($id)
    {
        $employee = User::whereHas('roles', function ($q) {
            $q->where('name', 'employee');
        })->find($id);

        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        return response()->json(['status' => true, 'employee' => $employee]);
    }

    // ==========================================
    // 3️⃣.5 تقييم أداء الموظفين (طلاب الهيئة) — خاص بنائب العميد
    // GET /manager/employee-performance
    // React: ManagerEmployeesPage.jsx
    //
    // يحسب لكل موظف: عدد الشكاوى التي عالجها (أي حركة حالة قام بها)،
    // وعدد ما انتهى منها بـ resolved مقابل rejected، لإعطاء صورة سريعة
    // عن إنتاجية كل موظف لنائب العميد.
    // ==========================================
    public function employeePerformance(Request $request)
    {
        $sectorId = $request->query('sector_id') ?? $request->query('government_entity_id');

        $query = User::with('sector')
            ->whereHas('roles', fn($q) => $q->where('name', 'employee'));

        if ($sectorId) {
            $query->where('sector_id', $sectorId);
        }

        $employees = $query->get()->map(function ($employee) {
            // كل حركات الحالة التي قام بها هذا الموظف على أي شكوى
            $handled = ComplaintStatusHistory::where('handled_by', $employee->id);

            return [
                'id'               => $employee->id,
                'name'             => $employee->name,
                'email'            => $employee->email,
                'sector'           => $employee->sector->name ?? 'غير محدد',
                'total_actions'    => $handled->count(),
                'resolved_count'   => (clone $handled)->where('status', 'resolved')->count(),
                'rejected_count'   => (clone $handled)->where('status', 'rejected')->count(),
                'forwarded_count'  => (clone $handled)->where('status', 'forwarded')->count(),
                'processing_count' => (clone $handled)->where('status', 'processing')->count(),
                // ✅ جديد — تقييم النائب بالنجوم (1-5)، null لو لم يُقيَّم بعد
                'rating'           => $employee->manager_rating,
            ];
        })
            // ✅ جديد — ترتيب تنازلي: الموظف صاحب أكبر عدد شكاوى معالجة أولاً،
            // وصاحب أقل عدد آخراً، حسب الطلب الصريح
            ->sortByDesc('total_actions')
            ->values();

        return response()->json([
            'status'    => true,
            'employees' => $employees,
        ]);
    }

    // ==========================================
    // ✅ جديد — تقييم موظف بالنجوم (1-5) — خاص بنائب العميد فقط
    // PUT /manager/employees/{id}/rating
    // Body: { rating: 1|2|3|4|5 }
    // React: ManagerEmployeesPage.jsx — مكوّن النجوم القابل للنقر
    // ==========================================
    public function rateEmployee(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
        ]);

        $employee = User::whereHas('roles', fn($q) => $q->where('name', 'employee'))->find($id);

        if (!$employee) {
            return response()->json(['status' => false, 'message' => 'Employee not found.'], 404);
        }

        $employee->manager_rating = $request->rating;
        $employee->save();

        return response()->json([
            'status'  => true,
            'message' => 'Rating saved successfully.',
            'rating'  => $employee->manager_rating,
        ]);
    }

    // ==========================================
    // 4️⃣ تحديث الموظف — مصلح لدعم government_entity_id
    // ==========================================
    public function updateEmployee(Request $request, $id)
    {
        // ✅ إصلاح: دعم government_entity_id من الـ React
        if ($request->has('government_entity_id') && !$request->has('sector_id')) {
            $request->merge(['sector_id' => $request->government_entity_id]);
        }

        $request->validate([
            'sector_id' => 'sometimes|exists:sectors,sector_id'
        ]);

        $employee = User::whereHas('roles', fn($q) => $q->where('name', 'employee'))->find($id);

        if (!$employee) {
            return response()->json(['status' => false], 404);
        }

        $oldSector = $employee->sector_id;

        if ($request->has('sector_id')) {
            $employee->sector_id = $request->sector_id;
        }

        $employee->save();

        Cache::forget("employees:sector:$oldSector");
        Cache::forget("employees:sector:{$employee->sector_id}");
        Cache::forget("employees:all");

        return response()->json([
            'status'   => true,
            'message'  => 'Employee updated successfully.',
            'employee' => $employee
        ]);
    }

    // ==========================================
    // 5️⃣ حذف الموظف
    // ==========================================
    public function deleteEmployee($id)
    {
        $employee = User::whereHas('roles', fn($q) => $q->where('name', 'employee'))->find($id);

        if (!$employee) {
            return response()->json(['status' => false], 404);
        }

        Cache::forget("employees:sector:{$employee->sector_id}");
        Cache::forget("employees:all");
        $employee->delete();

        return response()->json(['status' => true, 'message' => 'Employee deleted successfully.']);
    }

    // ==========================================
    // 6️⃣ جلب القطاعات — مصلح لإرجاع entity_id أيضاً
    // ==========================================
    public function indexGovernment()
    {
        $governments = Cache::remember('sectors:all', 1800, fn() => Sector::get());

        return response()->json([
            'status'      => true,
            // ✅ إصلاح: أرجع entity_id و sector_id معاً للـ React
            'governments' => $governments->map(fn($s) => [
                'sector_id'   => $s->sector_id,
                'entity_id'   => $s->sector_id,   // alias للـ React
                'name'        => $s->name,
                'description' => $s->description,
            ])
        ]);
    }

    // ==========================================
    // 7️⃣ إضافة قطاع
    // ==========================================
    public function addGovernmentEntity(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $existing = Sector::where('name', $request->name)->first();
        if ($existing) {
            return response()->json(['status' => 'error', 'message' => 'Sector already exists'], 409);
        }

        $entity = Sector::create($request->all());
        Cache::forget('sectors:all');

        return response()->json(['status' => 'success', 'data' => $entity], 201);
    }

    // ==========================================
    // 8️⃣ حذف قطاع
    // ==========================================
    public function deleteGovernmentEntity($id)
    {
        $entity = Sector::find($id);

        if (!$entity) {
            return response()->json(['status' => 'error', 'message' => 'Sector not found'], 404);
        }

        $entity->delete();
        Cache::forget('sectors:all');

        return response()->json(['status' => 'success', 'message' => 'Sector deleted successfully']);
    }

    // ==========================================
    // 9️⃣ مراقبة الشكاوى — مصلح: c.id → c.complaint_id
    // ==========================================


public function MonitoringComplains(Request $request)
{
    $perPage = 10;
    $page    = $request->get('page', 1);

    $data = Cache::remember("complaints:monitoring:page_$page", 300, function () use ($perPage) {
        return DB::table('complaint_status_histories as h')
            // ⬇️ تم تعديل الجزء التالي من c.complaint_id إلى c.id
            ->join('complaints as c', 'h.complaint_id', '=', 'c.id')
            ->join('users as citizen', 'c.user_id', '=', 'citizen.id')
            ->leftJoin('users as employee', 'h.handled_by', '=', 'employee.id')
            ->select([
                'c.reference_number',
                'citizen.name as citizen_name',
                'h.status',
                'h.note',
                'employee.name as handled_by_employee',
                'h.changed_at',
            ])
            ->orderByDesc('h.changed_at')
            ->paginate($perPage);
    });

    return response()->json($data);
}












    // ==========================================
    // 🔟 الإحصائيات
    // ==========================================
    public function statistics()
    {
        $stats = Cache::remember('complaints:statistics', 300, function () {
            $byStatus = Complaint::selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            return [
                'total'          => $byStatus->sum(),
                'new'            => $byStatus['new'] ?? 0,
                'processing'     => $byStatus['processing'] ?? 0,
                'resolved'       => $byStatus['resolved'] ?? 0,
                'rejected'       => $byStatus['rejected'] ?? 0,
                'forwarded'      => $byStatus['forwarded'] ?? 0,
                'Employee_Count' => User::role('employee')->count(),
            ];
        });

        return response()->json(['complaints' => $stats]);
    }

    // ==========================================
    // 1️⃣2️⃣ PDF يومي — مصلح: c.id → c.complaint_id
    // ==========================================
//  public function MonitoringComplainsDailyPDF(Request $request)
// {
//     // جلب التاريخ المرسل من الـ React
//     $date = $request->get('date');

//     $query = DB::table('complaint_status_histories as h')
//         ->join('complaints as c', 'h.complaint_id', '=', 'c.id')
//         ->join('users as citizen', 'c.user_id', '=', 'citizen.id')
//         ->leftJoin('users as employee', 'h.handled_by', '=', 'employee.id');

//     // إذا تم اختيار تاريخ معين من الواجهة نفلتر به، وإلا نجلب البيانات بدون فلتر تاريخ لمنع خروج الملف فارغاً
//     if ($date) {
//         $query->whereDate('h.changed_at', Carbon::parse($date)->toDateString());
//     }

//     $data = $query->select([
//             'c.reference_number',
//             'citizen.name as citizen_name',
//             'h.status',
//             'h.note',
//             'employee.name as handled_by_employee',
//             'h.changed_at',
//         ])
//         ->orderByDesc('h.changed_at')
//         ->get();

//     // توليد ملف الـ PDF وتمرير البيانات للـ View الخاص بك
//     $pdf = PDF::loadView('pdf.monitoring_daily', [
//         'data' => $data,
//         'date' => $date ?? Carbon::today()->toDateString()
//     ]);

//     return $pdf->download("monitoring_report_" . ($date ?? 'all') . ".pdf");
// }








public function MonitoringComplainsDailyPDF(Request $request)
{
    // استقبال التاريخ من الواجهة
    $date = $request->get('date');

    \Log::info('MonitoringComplainsDailyPDF called', [
        'raw_date_param' => $date,
        'all_query'      => $request->query(),
    ]);

    $query = DB::table('complaint_status_histories as h')
        ->join('complaints as c', 'h.complaint_id', '=', 'c.id')
        ->join('users as citizen', 'c.user_id', '=', 'citizen.id')
        ->leftJoin('users as employee', 'h.handled_by', '=', 'employee.id');

    // ✅ فقط نفلتر بالتاريخ إذا تم إرساله فعلياً
    // لا نفرض تاريخ اليوم تلقائياً، لأنه قد لا توجد بيانات لهذا اليوم بالتحديد
    // وبهذا نمنع التقرير من أن يخرج فارغاً بدون داعٍ
    if (!empty($date)) {
        $formattedDate = Carbon::parse($date)->toDateString();
        $query->whereDate('h.changed_at', $formattedDate);
    }

    $data = $query->select([
            'c.reference_number',
            'citizen.name as citizen_name',
            'h.status',
            'h.note',
            'employee.name as handled_by_employee',
            'h.changed_at',
        ])
        ->orderByDesc('h.changed_at')
        ->get();

    \Log::info('MonitoringComplainsDailyPDF result count', ['count' => $data->count()]);

    // ✅ جديد — نفس إحصائيات لوحة الأدمن (statistics() فوق بالضبط)، مع نسبة
    // مئوية لكل حالة، لعرضها بأعلى تقرير النائب قبل جدول السجلات
    $byStatus = Complaint::selectRaw('status, COUNT(*) as total')
        ->groupBy('status')
        ->pluck('total', 'status');

    $totalComplaints = (int) $byStatus->sum();

    $statusCounts = [
        'new'        => (int) ($byStatus['new'] ?? 0),
        'processing' => (int) ($byStatus['processing'] ?? 0),
        'resolved'   => (int) ($byStatus['resolved'] ?? 0),
        'rejected'   => (int) ($byStatus['rejected'] ?? 0),
        'forwarded'  => (int) ($byStatus['forwarded'] ?? 0),
    ];

    // النسبة المئوية لكل حالة من إجمالي الشكاوى (صفر إذا ما في شكاوى إطلاقاً،
    // لتفادي القسمة على صفر)
    $statusPercentages = [];
    foreach ($statusCounts as $status => $count) {
        $statusPercentages[$status] = $totalComplaints > 0
            ? round(($count / $totalComplaints) * 100, 1)
            : 0.0;
    }

    $stats = [
        'total_complaints' => $totalComplaints,
        'status_counts'    => $statusCounts,
        'status_percentages' => $statusPercentages,
        'employee_count'   => User::role('employee')->count(),
    ];

    $pdf = PDF::loadView('pdf.monitoring_daily', [
        'data'  => $data,
        'date'  => !empty($date) ? Carbon::parse($date)->toDateString() : null,
        // ✅ جديد
        'stats' => $stats,
    ]);

    return $pdf->download("monitoring_report_" . (!empty($date) ? Carbon::parse($date)->toDateString() : 'all') . ".pdf");
}



}
