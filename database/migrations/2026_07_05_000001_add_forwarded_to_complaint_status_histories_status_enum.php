<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
|==========================================================================
| ⚠️ إصلاح جذري — عمود status بجدول complaint_status_histories كان ENUM
| يحصر القيم بـ ['new', 'processing', 'resolved', 'rejected'] فقط —
| 'forwarded' كانت ناقصة منه، رغم إنها موجودة أصلاً بعمود status بجدول
| complaints نفسه (['new','processing','resolved','forwarded','rejected']).
|
| بما إن MySQL يرفض بصمت أي قيمة مش موجودة بتعريف الـ ENUM (Data truncated
| for column 'status') — كان أي محاولة "Escalate to Manager" تفشل بالضبط
| بلحظة تسجيل السجل بجدول التاريخ (saveHistory)، رغم إن تحديث حالة الشكوى
| نفسها بجدول complaints كان ناجح 100%. بما إن العملية كلها ملفوفة بـ
| DB::transaction، كانت تتراجع بالكامل (rollback) فما ينفّذ أي تحديث إطلاقاً.
|
| ملاحظة: تعديل عمود ENUM موجود يتطلب SQL خام (MODIFY COLUMN) — Laravel's
| Schema Builder ما بيدعم تعديل قيم enum مباشرة بشكل قابل للـ rollback نظيف.
|==========================================================================
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE complaint_status_histories
            MODIFY COLUMN status ENUM('new', 'processing', 'resolved', 'forwarded', 'rejected') NOT NULL
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE complaint_status_histories
            MODIFY COLUMN status ENUM('new', 'processing', 'resolved', 'rejected') NOT NULL
        ");
    }
};
