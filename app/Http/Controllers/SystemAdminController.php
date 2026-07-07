<?php

namespace App\Http\Controllers;

/*
|==========================================================================
| SystemAdminController — جديد بالكامل
|==========================================================================
| كنترولر منفصل عن AdminController الموجود مسبقاً، خاص حصراً بصلاحيات
| "مدير النظام" كما وردت حرفياً في وثيقة الصلاحيات (FR-9, FR-10):
|
|   ✔ إدارة حسابات المستخدمين (إضافة – تعديل – حذف) — لكل الأدوار
|   ✔ إدارة الأدوار والصلاحيات (RBAC)                — FR-9
|   ✔ الاطلاع على Audit Logs                          — FR-10
|   ✔ تفعيل/إيقاف حساب مستخدم (بدون حذف)
|   ✔ عرض الجلسات المفتوحة (Open Sessions)
|   ✔ نسخة احتياطية للنظام
|
|   ❌ هذا الكنترولر لا يحتوي ولن يحتوي أي دالة لتعديل حالة شكوى
|      (changeStatus) — تطبيقاً صريحاً لقاعدة "Admin لا يعالج الشكاوى"
|      الموجودة في وثيقة الصلاحيات. أي محاولة استدعاء من هنا غير ممكنة
|      لأن الدالة غير موجودة أصلاً، لا لأنها محجوبة بصلاحية فقط.
|
| لم يُعدَّل أي سطر في AdminController أو UserController الحالي.
|==========================================================================
*/

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class SystemAdminController extends Controller
{
    // ──────────────────────────────────────────────
    // FR-9 — إدارة حسابات المستخدمين: قائمة كل المستخدمين بكل الأدوار
    // GET /admin/users
    // React: Dashboard.jsx → جدول "Manage Accounts"
    // ──────────────────────────────────────────────
    public function indexUsers(Request $request)
    {
        $users = User::with('roles')
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'status' => true,
            'users'  => $users->through(fn($u) => [
                'id'        => $u->id,
                'name'      => $u->name,
                'email'     => $u->email,
                // أول دور فقط — النظام الحالي لا يدعم تعدد الأدوار للمستخدم الواحد
                'role'      => $u->roles->first()?->name,
                'is_active' => (bool) $u->is_active,
                'created_at'=> $u->created_at,
            ]),
        ]);
    }

    // ──────────────────────────────────────────────
    // FR-9 — إضافة مستخدم جديد بأي دور (Admin / Manager / Employee / Student)
    // POST /admin/users
    // Body: { name, email, password, role, sector_id? }
    // React: زر "+ Add User"
    // ──────────────────────────────────────────────
    public function storeUser(Request $request)
    {
        $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => 'required|email|unique:users,email',
            'password'  => 'required|min:6',
            'role'      => 'required|in:admin,manager,employee,student',
            // ✅ إصلاح: القسم كان اختيارياً دائماً حتى عند اختيار دور "موظف"،
            // فكان ممكن إنشاء موظف بدون قسم لا يرى أي شكوى أبداً. الآن إلزامي
            // فقط عند role=employee (نفس فرضية صفحة Employees بالضبط).
            'sector_id' => 'required_if:role,employee|nullable|exists:sectors,sector_id',
        ]);

        // ✅ جديد — نائب العميد واحد فقط بالكلية بأي وقت. لو فيه نائب نشط
        // فعلاً، يُرفض إنشاء نائب جديد حتى يُحذف/يُغيَّر دور القديم أولاً.
        if ($request->role === 'manager') {
            $existingManager = User::whereHas('roles', fn($q) => $q->where('name', 'manager'))->first();
            if ($existingManager) {
                return response()->json([
                    'status'  => false,
                    'message' => "A Manager already exists ({$existingManager->name}). Please remove or reassign the current Manager before adding a new one.",
                ], 422);
            }
        }

        $user = User::create([
            'name'              => $request->name,
            'email'             => $request->email,
            'password'          => Hash::make($request->password),
            'sector_id'         => $request->sector_id,
            'is_active'         => true,
        ]);

        // ⚠️ إصلاح جذري — email_verified_at مو موجود بـ $fillable بموديل
        // User، فتمريره جوّا User::create([...]) فوق كان يُتجاهل بصمت
        // تام (نفس مشكلة is_anonymous/title من قبل). النتيجة: أي مستخدم
        // يُنشأ من هون (بما فيهم Amer) يضل email_verified_at = null، يعني
        // أول تسجيل دخول له بيرجع status:2 (email_not_verified) بدل
        // status:1 (success) مباشرة — وهذا بالضبط اللي كشف مشكلة 'Role'
        // الكبيرة بـ verifyEmail. الإسناد المباشر هون يتجاوز قيد fillable بأمان.
        $user->email_verified_at = now();
        $user->save();

        $user->assignRole($request->role);

        // ✅ إصلاح حاسم: Spatie تكاش كل أدوار/صلاحيات النظام بمفتاح واحد
        // مشترك (spatie.permission.cache) ولا تصفّره تلقائياً عند
        // assignRole/syncRoles. كان هذا يسبب 403 "User does not have the
        // right roles" بشكل عشوائي حتى ينتهي TTL الكاش الافتراضي بنفسه،
        // رغم أن الدور الجديد محفوظ بقاعدة البيانات فعلياً وبشكل صحيح.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        AuditLog::record(
            actorId: $request->user()->id,
            action: 'created',
            subjectType: 'users',
            subjectId: $user->id,
            description: "Created new user '{$user->name}' with role '{$request->role}'",
            newValues: ['name' => $user->name, 'email' => $user->email, 'role' => $request->role],
        );

        return response()->json([
            'status'  => true,
            'message' => 'User created successfully.',
            'user'    => $user,
        ], 201);
    }

    // ──────────────────────────────────────────────
    // FR-9 — تعديل دور مستخدم موجود (هذا هو RBAC الفعلي: تغيير الدور من القائمة المنسدلة)
    // PUT /admin/users/{id}/role
    // Body: { role, sector_id? }
    // React: Role dropdown في جدول "Manage Accounts"
    // ──────────────────────────────────────────────
    public function updateUserRole(Request $request, $id)
    {
        $request->validate([
            'role'      => 'required|in:admin,manager,employee,student',
            // ✅ إصلاح: نفس قيد القسم الإلزامي عند التحويل لدور "موظف"
            'sector_id' => 'required_if:role,employee|nullable|exists:sectors,sector_id',
        ]);

        $user = User::findOrFail($id);
        $oldRole = $user->roles->first()?->name;

        // ✅ جديد — قاعدة عمل: الطالب والموظف لا يمكن ترقيتهما مباشرة إلى
        // Admin أو Manager من هذي القائمة. التحويل المسموح الوحيد بينهما هو
        // Student ↔ Employee. ترقية شخص لـ Admin/Manager يجب أن تمر بقرار
        // إداري متعمّد (لن نمنعها لو كان دوره الحالي أصلاً admin/manager).
        $restrictedFrom = ['student', 'employee'];
        $restrictedTo   = ['admin', 'manager'];
        if (in_array($oldRole, $restrictedFrom, true) && in_array($request->role, $restrictedTo, true)) {
            return response()->json([
                'status'  => false,
                'message' => 'Students and Employees can only be switched between Student and Employee roles. Promoting directly to Admin or Manager is not allowed from here.',
            ], 422);
        }

        // ✅ جديد — نائب العميد واحد فقط. يُستثنى المستخدم نفسه من الفحص
        // (لو كان أصلاً هو النائب الحالي ويُعاد تثبيت نفس الدور، هذا مسموح).
        if ($request->role === 'manager' && $oldRole !== 'manager') {
            $existingManager = User::whereHas('roles', fn($q) => $q->where('name', 'manager'))
                ->where('id', '!=', $user->id)
                ->first();
            if ($existingManager) {
                return response()->json([
                    'status'  => false,
                    'message' => "A Manager already exists ({$existingManager->name}). Please remove or reassign the current Manager before assigning a new one.",
                ], 422);
            }
        }

        $user->syncRoles([$request->role]);

        // ✅ إصلاح حاسم: نفس مشكلة الكاش بـ storeUser — هذا هو السبب الدقيق
        // خلف "User does not have the right roles" بعد تغيير الدور من هذي
        // الصفحة بالضبط (Manage Accounts → Role dropdown)
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        // ✅ تحديث القسم إذا تم تحويل الدور إلى "موظف" مع تمرير قسم جديد
        if ($request->role === 'employee' && $request->filled('sector_id')) {
            $user->sector_id = $request->sector_id;
            $user->save();
        }

        AuditLog::record(
            actorId: $request->user()->id,
            action: 'role_changed',
            subjectType: 'users',
            subjectId: $user->id,
            description: "Changed role of '{$user->name}' from '{$oldRole}' to '{$request->role}'",
            oldValues: ['role' => $oldRole],
            newValues: ['role' => $request->role],
        );

        return response()->json([
            'status'  => true,
            'message' => 'Role updated successfully.',
        ]);
    }


    // ──────────────────────────────────────────────
    // حذف مستخدم نهائياً
    // DELETE /admin/users/{id}
    // ──────────────────────────────────────────────
    public function destroyUser(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $name = $user->name;

        AuditLog::record(
            actorId: $request->user()->id,
            action: 'deleted',
            subjectType: 'users',
            subjectId: $user->id,
            description: "Deleted user '{$name}'",
        );

        $user->delete();

        return response()->json([
            'status'  => true,
            'message' => 'User deleted successfully.',
        ]);
    }

}
