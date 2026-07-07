<?php

namespace App\Services;

use App\Models\Complaint;
use Exception;
use Illuminate\Support\Facades\DB;

/*
|==========================================================================
| ComplaintLockService — التحكم بالتزامن (Concurrency Control)
|==========================================================================
| منطق القفل (Pessimistic Locking) على مستوى الشكوى الفردية، لمنع موظفين
| اثنين بنفس القسم من فتح والعمل على نفس الشكوى بالتزامن.
|
| - acquireLock(): يُستدعى عند فتح الشكوى (تفاصيل/مودال) — يفشل لو كانت
|   مقفولة فعلياً لموظف آخر.
| - releaseLock(): يُستدعى حصراً بثلاث حالات: رفض (rejected)، إنجاز نهائي
|   (resolved)، أو تحويل لزميل (transferToColleague).
| ⚠️ لا يوجد أي فك قفل تلقائي بسبب الوقت — القفل يبقى إلى أن يُتخذ أحد
| الإجراءات الثلاثة أعلاه صراحةً، بصرف النظر عن مدة عدم النشاط.
|==========================================================================
*/
class ComplaintLockService
{
    // ⛔ لم تعد تُستخدم فعلياً بعد إلغاء الفك التلقائي (expireIfStale معطّلة)،
    // أبقيتها فقط لو احتجتوها مستقبلاً كمرجع
    public const LOCK_TIMEOUT_MINUTES = 5;

    /**
     * محاولة قفل الشكوى لصالح هذا الموظف عند فتحها للعرض.
     * يرمي استثناء لو كانت مقفولة فعلياً لموظف آخر (والقفل لم ينتهِ).
     */
    public function acquireLock(string $referenceNumber, int $userId): Complaint
    {
        return DB::transaction(function () use ($referenceNumber, $userId) {
            $complaint = Complaint::where('reference_number', $referenceNumber)
                ->lockForUpdate()
                ->firstOrFail();

            $this->expireIfStale($complaint);

            // مقفولة فعلياً لموظف آخر — القفل ما بينفك تلقائياً بعد الآن
            if ($complaint->locked_by && $complaint->locked_by !== $userId) {
                $lockedByName = $complaint->lockedByUser?->name ?? 'another staff member';
                throw new Exception(
                    "This complaint is currently being reviewed by {$lockedByName}. Please try again later."
                );
            }

            // إما غير مقفولة، أو مقفولة لنفس الموظف (إعادة فتحه لها يجدد القفل)
            $complaint->locked_by = $userId;
            $complaint->locked_at = now();
            $complaint->save();

            return $complaint->fresh();
        });
    }

    /**
     * تجديد القفل (Heartbeat) — يُستدعى بشكل دوري بينما الموظف لا يزال
     * يستعرض الشكوى، حتى لا ينتهي القفل تلقائياً وهو يعمل عليها فعلياً.
     */
    public function renewLock(string $referenceNumber, int $userId): Complaint
    {
        return DB::transaction(function () use ($referenceNumber, $userId) {
            $complaint = Complaint::where('reference_number', $referenceNumber)
                ->lockForUpdate()
                ->firstOrFail();

            if ($complaint->locked_by !== $userId) {
                throw new Exception("You no longer hold the lock on this complaint.");
            }

            $complaint->locked_at = now();
            $complaint->save();

            return $complaint->fresh();
        });
    }

    /**
     * فك القفل صريحاً — يُستدعى عند الرفض، التحويل لزميل، أو أي إجراء
     * نهائي آخر على الشكوى.
     */
    public function releaseLock(string $referenceNumber, ?int $userId = null): Complaint
    {
        return DB::transaction(function () use ($referenceNumber, $userId) {
            $complaint = Complaint::where('reference_number', $referenceNumber)
                ->lockForUpdate()
                ->firstOrFail();

            // لو تم تمرير userId، تأكد أن نفس الموظف هو من يملك القفل
            if ($userId !== null && $complaint->locked_by && $complaint->locked_by !== $userId) {
                throw new Exception("You do not hold the lock on this complaint.");
            }

            $complaint->locked_by = null;
            $complaint->locked_at = null;
            $complaint->save();

            return $complaint->fresh();
        });
    }

    /**
     * ⚠️ تعديل جذري حسب الطلب الصريح — كانت هاي الدالة تفكّ القفل تلقائياً
     * بعد 5 دقائق بدون تفاعل. تم إلغاء هذا السلوك بالكامل: الموظف ممكن
     * يستلم شكوى وينتهي دوامه قبل ما يحلّها (يسكّر المتصفح، يروح لبيته)،
     * وما لازم شكوى تنفتح تلقائياً لزميل تاني بسبب انتهاء وقت بس. القفل
     * هلق ما ينفك إلا بالطرق الصريحة الثلاث: رفض (rejected)، إنجاز نهائي
     * (resolved)، أو تحويل لزميل (transferToColleague) — تماماً متل ما
     * اتفقنا سابقاً. الدالة نفسها أُبقيت (بدل حذفها) حتى لا نكسر أي مكان
     * يستدعيها (acquireLock, indexByEntity)، بس صارت لا تفعل شيء إطلاقاً.
     */
    public function expireIfStale(Complaint $complaint): void
    {
        // ⛔ معطّلة عمداً — لا يوجد أي فك قفل تلقائي بسبب الوقت بعد الآن
        return;
    }
}
