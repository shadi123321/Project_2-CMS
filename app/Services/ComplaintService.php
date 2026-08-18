<?php

namespace App\Services;

use App\Repositories\ComplaintRepository;
use App\Services\ComplaintLockService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;


class ComplaintService
{
    protected ComplaintRepository $complaintRepo;
    protected ComplaintLockService $lockService;
    protected $notificationService;

    public function __construct(ComplaintRepository $complaintRepo, ComplaintLockService $lockService,ComplaintNotificationService $notificationService)
    {
        $this->complaintRepo = $complaintRepo;
        $this->lockService   = $lockService;
        $this->notificationService = $notificationService;
    }

    /* =========================
       Change Complaint Status
    ========================== */
    public function changeStatus(array $data)
    {
        return DB::transaction(function () use ($data) {

            /* ---------- Row Lock ---------- */
            $complain = $this->complaintRepo
                ->findByReferenceForUpdate($data['reference_number']);

            if (!$complain) {
                throw new Exception("Complaint not found");
            }

            /* ---------- Closed Complaint ---------- */
            if (in_array($complain->status, ['resolved', 'rejected'])) {
                throw new Exception(
                    "This complaint is already closed and cannot be modified."
                );
            }

            $userId = Auth::id();


            /* ---------- Status Transition ---------- */
            $this->validateStatusTransition(
                $complain->status,
                $data['status']
            );

            /* ---------- Update Status ---------- */
            $this->complaintRepo
                ->updateStatus($complain, $data['status']);

            $this->complaintRepo->saveHistory(
                $complain,
                $userId,
                $data['status'],
                $data['note'] ?? null
            );

            /* ---------- Invalidate Cache ---------- */
            Cache::forget("complaint:last-history:{$complain->id}");
            // ⚠️ إصلاح — كان مكتوب "complaint:details:{id}" (بالجمع)،
            // بينما StudentController::show() فعلياً بيخزّن وبيقرأ
            // بمفتاح "complaint:{id}:detail" (بالمفرد). المفتاحين
            // مختلفين تماماً بنظر لارافيل، فهاد التفريغ كان عملياً
            // بيمسح مفتاح محدا بيقرأه أصلاً — والمفتاح الحقيقي كان
            // ضل معبّى بالكاش القديم لغاية 10 دقايق بعد كل تغيير حالة
            Cache::forget("complaint:{$complain->id}:detail");

            // ✅ جديد — كان ناقص بالكامل. الطالب صاحب الشكوى شايف
            // حالتها ضمن قائمة "شكاواي" (myComplaints)، وهاي مخزّنة
            // بالكاش لحالها لكل طالب. بدون هالسطر، تغيير الحالة كان
            // بيصير فعلياً بقاعدة البيانات بس الطالب بيضل شايف الحالة
            // القديمة بقائمته لغاية 10 دقايق — بالضبط التضارب المقصود
            Cache::forget("user:{$complain->user_id}:complaints");
            Cache::forget("user:{$complain->user_id}:complaints:latest5");
            Cache::forget("user:{$complain->user_id}:complaints:status_count");

            // ✅ محدَّث حسب توضيح صريح لاحق — القفل (الموروث من فتح
            // الشكوى بـ view) يُفكّ بأربع حالات: 1) رفض 2) إنجاز نهائي
            // 3) تحويل لزميل (تُفكّه transferToColleague بملف
            // UserController وتُعيد قفلها للزميل الجديد مباشرة)
            // 4) تصعيد للنائب (forwarded) — بمجرد ما توصل للنائب، الموظف
            // لم يعد مسؤولاً عنها، فتُفكّ القفل هون كمان. الحالة الوحيدة
            // اللي تُبقي القفل فعلياً هي processing (الموظف لسا شغّال عليها).
            if (in_array($data['status'], ['rejected', 'resolved', 'forwarded'], true)) {
                try {
                    // بدون تمرير userId: فكّ القفل بالقوة بصرف النظر عمّن
                    // يملكه فعلياً (مثلاً لو النائب هو من أنجزها لا الموظف)
                    $this->lockService->releaseLock($complain->reference_number);
                } catch (\Exception $e) {
                    // لا نفشل كامل العملية لو فك القفل فشل لسبب هامشي —
                    // تغيير الحالة نفسه أهم وقد نجح فعلاً
                }
            }
Log::info('Before notification');

$this->notificationService->sendStatusChangedNotification($complain);

Log::info('After notification');
            return $complain;
        });
    }

    /* =========================
       Manager Final Decision
       ⚠️ كانت مفقودة بالكامل — الكونترولر (managerDecision) كان يستدعيها
       وهي غير موجودة إطلاقاً، فكان أي طلب PUT /manager/decision يطيح
       بخطأ Fatal (Call to undefined method) حتى لو حلّينا مشكلة
       ManagerDecisionRequest المفقودة لحالها بدون هاي الدالة.
    ========================== */
    public function managerDecision(array $data)
    {
        return DB::transaction(function () use ($data) {

            /* ---------- Row Lock ---------- */
            $complain = $this->complaintRepo
                ->findByReferenceForUpdate($data['reference_number']);

            if (!$complain) {
                throw new Exception("Complaint not found");
            }

            // القرار النهائي يُتخذ فقط على الشكاوى المصعّدة (forwarded) —
            // نفس القيد اللي forwardedComplaints() تعرضه لصفحة النائب أصلاً
            if ($complain->status !== 'forwarded') {
                throw new Exception(
                    "Only forwarded complaints can receive a manager decision. This complaint is currently '{$complain->status}'."
                );
            }

            // decision=resolved → إنجاز نهائي وإغلاق
            // decision=return_to_employee → رجوع للموظف ليكمل معالجتها (processing)
            $newStatus = $data['decision'] === 'resolved' ? 'resolved' : 'processing';

            $this->complaintRepo->updateStatus($complain, $newStatus);

            $this->complaintRepo->saveHistory(
                $complain,
                Auth::id(),
                $newStatus,
                $data['note']
            );

            Cache::forget("complaint:last-history:{$complain->id}");
            // ⚠️ نفس إصلاح المفتاح المطبَّق بـ changeStatus أعلاه
            Cache::forget("complaint:{$complain->id}:detail");
            Cache::forget("user:{$complain->user_id}:complaints");
            Cache::forget("user:{$complain->user_id}:complaints:latest5");
            Cache::forget("user:{$complain->user_id}:complaints:status_count");

            // ✅ نفس قاعدة فك القفل المطبَّقة بـ changeStatus: فقط عند
            // resolved يُفكّ القفل بالقوة. return_to_employee (processing)
            // يبقي القفل كما هو — الموظف لسا مسؤول عنها فعلياً
            if ($newStatus === 'resolved') {
                try {
                    $this->lockService->releaseLock($complain->reference_number);
                } catch (\Exception $e) {
                    // لا نفشل كامل العملية لو فك القفل فشل لسبب هامشي
                }
            }

            return $complain;
        });
    }

    /* =========================
       Status Rules
    ========================== */
    protected function validateStatusTransition(string $currentStatus,  string $newStatus ): void
     {
        switch ($newStatus) {
            case 'processing':
                if ($currentStatus !== 'new') {
                    throw new Exception(
                        "Only NEW complaints can move to PROCESSING."
                    );
                }
                break;

            case 'resolved':
                if ($currentStatus !== 'processing') {
                    throw new Exception(
                        "Only PROCESSING complaints can be resolved."
                    );
                }
                break;

            case 'rejected':
                if ($currentStatus !== 'new') {
                    throw new Exception(
                        "Only NEW complaints can be rejected."
                    );
                }
                break;

            // ⚠️ إصلاح — 'forwarded' (زر Escalate to Manager) ما كانت
            // إلها أي حالة بهاد الـ switch إطلاقاً! يعني حتى لو صلّحنا
            // الـ FormRequest، كانت رح تُقبل بصمت بدون أي تحقق فعلي من
            // منطقية الانتقال. الموظف يقدر يصعّد من new مباشرة أو من
            // processing (بعد ما بدأ يشتغل عليها) — أي حالة تانية ممنوعة
            case 'forwarded':
                if (!in_array($currentStatus, ['new', 'processing'], true)) {
                    throw new Exception(
                        "Only NEW or PROCESSING complaints can be escalated to the Manager."
                    );
                }
                break;

            case 'new':
                throw new Exception("Cannot revert back to NEW.");
        }
    }
}
