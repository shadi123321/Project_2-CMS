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
|   مقفولة فعلياً لموظف آخر وقفله لم ينتهِ بعد.
| - releaseLock(): تصرف صريح (رفض / تحويل لزميل / إغلاق الشكوى).
| - LOCK_TIMEOUT_MINUTES: القفل يُعتبر منتهي الصلاحية تلقائياً بعد هذي
|   المدة من عدم التفاعل، فيستطيع أي موظف آخر فتحها من جديد.
|==========================================================================
*/
class ComplaintLockService
{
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

            // مقفولة فعلياً لموظف آخر ولم تنتهِ صلاحية القفل بعد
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
     * فحص هل القفل الحالي على الشكوى انتهت صلاحيته (5 دقائق بدون تفاعل)،
     * وإذا كان كذلك يفكّه أوتوماتيكياً.
     */
    public function expireIfStale(Complaint $complaint): void
    {
        if (!$complaint->locked_by || !$complaint->locked_at) {
            return;
        }

        if ($complaint->locked_at->lt(now()->subMinutes(self::LOCK_TIMEOUT_MINUTES))) {
            $complaint->locked_by = null;
            $complaint->locked_at = null;
            $complaint->save();
        }
    }
}
