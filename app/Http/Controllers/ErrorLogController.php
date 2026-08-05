<?php

namespace App\Http\Controllers;

use App\Models\ErrorLog;
use Illuminate\Http\Request;

/*
|==========================================================================
| ✅ جديد بالكامل — ErrorLogController
|==========================================================================
| يغذّي واجهة "تتبّع الأخطاء" الجديدة بلوحة الأدمن. البيانات تُملأ تلقائياً
| من AppServiceProvider (استماع لأي Exception يصير بالتطبيق) — هذا
| الكنترولر للقراءة/الإدارة فقط، ما بيكتب أي شيء بنفسه.
|==========================================================================
*/
class ErrorLogController extends Controller
{
    // ──────────────────────────────────────────────
    // GET /admin/error-logs
    // Query params (كلها اختيارية):
    //   ?resolved=0|1        فلترة حسب حالة المراجعة
    //   ?exception_class=... فلترة حسب نوع الخطأ (بحث جزئي)
    //   ?from=YYYY-MM-DD     من تاريخ
    //   ?to=YYYY-MM-DD       إلى تاريخ
    // ──────────────────────────────────────────────
    public function index(Request $request)
    {
        $query = ErrorLog::with('user:id,name')->latest();

        if ($request->filled('resolved')) {
            $query->where('is_resolved', $request->boolean('resolved'));
        }

        if ($request->filled('exception_class')) {
            $query->where('exception_class', 'like', '%' . $request->exception_class . '%');
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', $request->from);
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', $request->to);
        }

        $logs = $query->paginate(10);

        return response()->json([
            'status' => true,
            // ✅ عدّاد سريع لعرضه بأعلى الواجهة (مثلاً "3 unresolved errors")
            'unresolved_count' => ErrorLog::where('is_resolved', false)->count(),
            'logs'   => $logs,
        ]);
    }

    // ──────────────────────────────────────────────
    // GET /admin/error-logs/{id}
    // التفاصيل الكاملة لخطأ واحد (بما فيها الـ stack trace كامل)
    // ──────────────────────────────────────────────
    public function show($id)
    {
        $log = ErrorLog::with('user:id,name')->findOrFail($id);

        return response()->json([
            'status' => true,
            'log'    => $log,
        ]);
    }

    // ──────────────────────────────────────────────
    // PUT /admin/error-logs/{id}/resolve
    // يعلّم الخطأ كـ "تمت مراجعته" — ما بيحذفه، بس بيشيله من العداد
    // ──────────────────────────────────────────────
    public function markResolved($id)
    {
        $log = ErrorLog::findOrFail($id);
        $log->update(['is_resolved' => true]);

        return response()->json([
            'status'  => true,
            'message' => 'Marked as resolved.',
        ]);
    }

    // ──────────────────────────────────────────────
    // DELETE /admin/error-logs/{id}
    // ──────────────────────────────────────────────
    public function destroy($id)
    {
        ErrorLog::findOrFail($id)->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Log entry deleted.',
        ]);
    }

    // ──────────────────────────────────────────────
    // DELETE /admin/error-logs
    // تفريغ كامل — مفيد بعد ما يراجع الأدمن كل شي وما بده يتراكم الجدول
    // ──────────────────────────────────────────────
    public function clear()
    {
        ErrorLog::truncate();

        return response()->json([
            'status'  => true,
            'message' => 'All error logs cleared.',
        ]);
    }
}
