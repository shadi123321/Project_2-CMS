<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|==========================================================================
| Migration جديدة — جدول audit_logs
|==========================================================================
| الغرض: تنفيذ FR-10 (الاطلاع على Audit Logs) لدور Admin حصراً.
| تسجّل كل عملية إدارية حساسة: إضافة/تعديل/حذف مستخدم، تغيير دور،
| تغيير صلاحية — دون التأثير على أي جدول موجود سابقاً.
|==========================================================================
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            // من قام بالعملية (عادة Admin، لكن نتركها مرنة لأي دور لاحقاً)
            $table->unsignedBigInteger('actor_id');
            $table->foreign('actor_id')->references('id')->on('users')->onDelete('cascade');

            // نوع العملية: created | updated | deleted | role_changed | status_toggled ...
            $table->string('action');

            // الكيان المتأثر: users | roles | sectors ...
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id')->nullable();

            // وصف نصي مختصر يظهر مباشرة في واجهة Audit Log
            $table->text('description')->nullable();

            // القيم قبل وبعد التعديل (JSON) لتدقيق أدق عند الحاجة
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
