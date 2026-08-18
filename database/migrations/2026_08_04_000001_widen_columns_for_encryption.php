<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/*
|==========================================================================
| ✅ جديد — توسيع الأعمدة استعداداً لتشفير university_id و academic_year
|==========================================================================
| نفس سبب توسيع name سابقاً: القيمة المشفّرة أطول بكثير من الأصلية.
|
| ⚠️ حذف قيد UNIQUE عن university_id — هذا مقصود وليس سهواً: التشفير
| بلارافيل غير حتمي (IV عشوائي بكل عملية تشفير)، يعني نفس الرقم الجامعي
| بينتج قيمة مشفّرة مختلفة كل مرة يُخزَّن فيها. قيد UNIQUE على القيمة
| المشفّرة نفسها كان رح يصير عديم الفائدة تماماً (يقارن نصوص مشفّرة
| مختلفة دائماً، حتى لو الرقم الجامعي الحقيقي وراها متطابق) — فأبقاؤه
| كان وهم أمان بدون فائدة فعلية. إذا احتجتوا تفرّد حقيقي على الرقم
| الجامعي مستقبلاً، الحل الصحيح هو عمود "بصمة بحث" إضافي (blind index:
| hash ثابت غير قابل للعكس للرقم الأصلي) يُقارَن عليه UNIQUE، منفصل عن
| العمود المشفّر — نقطة خارج نطاق هذا التعديل الحالي.
|==========================================================================
*/
// return new class extends Migration
// {
//     public function up(): void
//     {
//         Schema::table('users', function (Blueprint $table) {
//             $table->dropUnique(['university_id']);
//         });

//         // SQL خام بدل Schema::change() لعدم توفر حزمة doctrine/dbal بالمشروع
//         DB::statement('ALTER TABLE users MODIFY COLUMN university_id TEXT NULL');
//         DB::statement('ALTER TABLE users MODIFY COLUMN academic_year TEXT NULL');
//     }

//     public function down(): void
//     {
//         DB::statement('ALTER TABLE users MODIFY COLUMN university_id VARCHAR(9) NULL');
//         DB::statement('ALTER TABLE users MODIFY COLUMN academic_year TINYINT UNSIGNED NULL');

//         Schema::table('users', function (Blueprint $table) {
//             $table->unique('university_id');
//         });
//     }
// };
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['university_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('university_id')->nullable()->change();
            $table->text('academic_year')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('university_id', 9)->nullable()->change();
            $table->unsignedTinyInteger('academic_year')->nullable()->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('university_id');
        });
    }
};
