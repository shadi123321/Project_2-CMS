<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;


class AdminSeeder extends Seeder
{
    public function run(): void
    {
             //  $admin = User::where('email', 'admin@test.com')->first();

        // لا تنشئ مستخدم جديد إذا كان موجودًا
        if (!User::where('email', 'alsrawe090@gmail.com')->exists()) {
            $admin = User::create([
                'name'              => 'Super Admin',
                'email'             => 'alsrawe090@gmail.com',
                'password'          => Hash::make('12345'),
                'Role_status' => 2,

             ]);

            // ⚠️ إصلاح — email_verified_at مو موجود بـ $fillable بموديل
            // User، فـ User::create([...]) كان رح يتجاهله بصمت (نفس مشكلة
            // is_anonymous/title اللي انصلحت بجلسة سابقة). بدونه، حساب
            // الأدمن هذا كان رح يُطلب منه رمز تحقق (OTP) عند أول تسجيل
            // دخول رغم إنه حساب تجريبي جاهز. الإسناد المباشر هون (مو عبر
            // fill/create/update) يتجاوز قيد fillable بأمان.
            $admin->email_verified_at = now();
            $admin->save();

            $admin->assignRole('admin'); // Spatie
        }
    }
}
