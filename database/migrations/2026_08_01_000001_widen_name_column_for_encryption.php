<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
|==========================================================================
| ✅ جديد — توسيع عمود name استعداداً لتشفيره
|==========================================================================
| كان العمود string (VARCHAR 255) — القيمة المشفّرة (عبر cast 'encrypted')
| أطول بكثير من النص الأصلي: Laravel يخزّن IV + MAC + النص المشفّر مع بعض
| كـ JSON مُرمَّز بـ base64، فاسم قصير متل "Ahmad Khaled" (12 حرف) يصير
| بعد التشفير ~180-220 حرف تقريباً. أي اسم أطول شوي كان ممكن يتجاوز حد الـ
| 255 حرف ويسبب خطأ قص بيانات (Data truncated) بصمت أو رفض من قاعدة
| البيانات. TEXT ما إله حد عملي يستاهل القلق منه لاسم شخص.
|==========================================================================
*/
return new class extends Migration
{
    public function up(): void
    {
        // ⚠️ استخدمت SQL خام بدل Schema::table()->change() لأن هذا
        // يتطلب حزمة doctrine/dbal، وهي غير مثبَّتة بالمشروع (composer.json)
        DB::statement('ALTER TABLE users MODIFY COLUMN name TEXT NOT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users MODIFY COLUMN name VARCHAR(255) NOT NULL');
    }
};
