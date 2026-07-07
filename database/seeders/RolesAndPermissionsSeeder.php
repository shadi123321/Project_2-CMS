<?php

namespace Database\Seeders;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
 public function run()
    {
        // الصلاحيات
        Permission::firstOrCreate(['name' => 'submit complaint']);
        Permission::firstOrCreate(['name' => 'view complaint']);
        Permission::firstOrCreate(['name' => 'update complaint']);
        Permission::firstOrCreate(['name' => 'manage users']);
        Permission::firstOrCreate(['name' => 'manage roles']);

        // ⚠️ إصلاح — هاي الصلاحيات كانت محذوفة بالنسخة اللي وصلتني، وهي
        // ضرورية لدور manager وميزات الأدمن (Audit/Backup/user status)
        Permission::firstOrCreate(['name' => 'view escalated complaints']);
        Permission::firstOrCreate(['name' => 'resolve complaint']);
        Permission::firstOrCreate(['name' => 'view audit logs']);
        Permission::firstOrCreate(['name' => 'manage user status']);
        Permission::firstOrCreate(['name' => 'create backup']);

        // الأدوار
        $citizen  = Role::firstOrCreate(['name' => 'student']);
        $employee = Role::firstOrCreate(['name' => 'employee']);
        $admin    = Role::firstOrCreate(['name' => 'admin']);

        // ⚠️ إصلاح — دور manager كان محذوفاً بالكامل من هاي النسخة! بدونه
        // PUT /admin/users/{id}/role ما بيقدر يحوّل حدا لـ manager أبداً
        // (Spatie::assignRole('manager') كان رح يفشل صامتاً أو يرمي خطأ
        // "Role does not exist"), وكل route محمي بـ role:manager (شكاوى
        // النائب، القرار النهائي...) كان رح يرفض أي حدا حتى لو كان معيّن
        // له الدور نظرياً، لأن الدور نفسه غير موجود بجدول roles أصلاً.
        $manager = Role::firstOrCreate(['name' => 'manager']);

        // ربط صلاحيات بالأدوار
        $citizen->givePermissionTo(['submit complaint', 'view complaint']);
        $employee->givePermissionTo(['view complaint', 'update complaint']);
        $manager->givePermissionTo(['view escalated complaints', 'resolve complaint']);
        $admin->givePermissionTo(Permission::all());
    }
}
