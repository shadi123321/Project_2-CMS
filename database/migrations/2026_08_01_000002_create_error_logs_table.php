<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
|==========================================================================
| ✅ جديد — جدول error_logs لواجهة تتبّع الأخطاء بلوحة الأدمن
|==========================================================================
| بدل قراءة storage/logs/laravel.log كملف نصي خام (هش، صعب الفلترة،
| ومحفوف بمخاطر أمنية لو انكشف عن طريق الخطأ)، أي خطأ (Exception) يصير
| بالتطبيق يُسجَّل هون كصف منظّم بقاعدة البيانات — قابل للفلترة والترتيب
| والحذف من واجهة حقيقية.
|==========================================================================
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_logs', function (Blueprint $table) {
            $table->id();

            // نوع الخطأ (اسم الكلاس الكامل، مثلاً: Illuminate\Database\QueryException)
            $table->string('exception_class');

            // رسالة الخطأ نفسها
            $table->text('message');

            // مكان حدوث الخطأ بالكود
            $table->string('file')->nullable();
            $table->unsignedInteger('line')->nullable();

            // الـ stack trace كامل (لأغراض تشخيص متقدّم عند الحاجة)
            $table->longText('trace')->nullable();

            // سياق الطلب اللي سبّب الخطأ (يساعد كتير بإعادة إنتاج المشكلة)
            $table->string('method', 10)->nullable();   // GET/POST/PUT/...
            $table->string('url')->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();

            // مين كان مسجّل دخوله وقت حدوث الخطأ (لو موجود)
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // ✅ لتمييز الأخطاء اللي الأدمن راجعها فعلاً عن الجديدة
            $table->boolean('is_resolved')->default(false);

            $table->timestamps();

            $table->index(['exception_class']);
            $table->index(['is_resolved']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_logs');
    }
};
