<?php

namespace App\Services;

use App\Jobs\SendFcmNotificationJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ComplaintNotificationService
{
    /**
     * إرسال إشعار عند تغيير حالة الشكوى (DB First ثم FCM)
     */
    public function sendStatusChangedNotification($complain)
    {
        $user = $complain->user; 
        
        Log::info("Processing notification for complaint: {$complain->reference_number}", [
            'has_user' => (bool)$user,
        ]);

        if (!$user) {
            Log::warning("Notification skipped: User not found for complaint: {$complain->reference_number}");
            return;
        }

        $title = "تحديث حالة الشكوى";
        $message = "تم تغيير حالة الشكوى رقم {$complain->reference_number} إلى: {$complain->status}";
        
        // البيانات التقنية الخاصة بالشكوى لتخزينها داخل الـ JSON (data)
        $notificationData = [
            'type' => 'status_changed',
            'reference_number' => $complain->reference_number,
            'status' => $complain->status,
        ];

        try {
            // 1. الحفظ المحلي في جدول الـ notifications أولاً (مع تخزين الـ title و message كأعمدة رئيسية)
            $user->notifications()->create([
                'id' => Str::uuid(),
                'type' => 'App\Notifications\ComplaintStatusChanged',
                'title' => $title,       // <-- تخزين العنوان في عمود مستقل
                'message' => $message,   // <-- تخزين النص في عمود مستقل
                'data' => $notificationData,
                'read_at' => null,
            ]);

            Log::info("Notification stored in DB successfully for complaint: {$complain->reference_number}");

        } catch (\Exception $e) {
            // تسجيل الخطأ إذا فشل الحفظ المحلي
            Log::error("Failed to store notification in DB: " . $e->getMessage());
            return; 
        }

        // 2. محاولة إرسال الـ FCM في النهاية بشكل آمن (Fault Tolerant)
        if (!empty($user->fcm_token)) {
            try {
                SendFcmNotificationJob::dispatch(
                    $user->fcm_token, 
                    $message, 
                    $title, 
                    $notificationData
                );
            } catch (\Exception $e) {
                Log::error("Failed to dispatch FCM Job: " . $e->getMessage());
            }
        } else {
            Log::info("FCM dispatch skipped: User has no FCM token for complaint: {$complain->reference_number}");
        }
    }

    /**
     * إرسال إشعار عند إضافة ملاحظة أو طلب مرفقات (DB First ثم FCM)
     */
    public function sendNoteAddedNotification($complaint)
    {
        $user = $complaint->user;
        
        if (!$user) {
            Log::warning("Note Notification skipped: User not found for complaint: {$complaint->reference_number}");
            return;
        }

        $title = "ملاحظة جديدة على الشكوى";
        $message = "يوجد ملاحظة جديدة أو طلب بخصوص الشكوى رقم: {$complaint->reference_number}";
        
        $notificationData = [
            'type' => 'request_note',
            'reference_number' => $complaint->reference_number,
        ];

        try {
            // 1. الحفظ المحلي في جدول الـ notifications أولاً (مع title و message المستقلين)
            $user->notifications()->create([
                'id' => Str::uuid(),
                'type' => 'App\Notifications\ComplaintNoteAdded',
                'title' => $title,
                'message' => $message,
                'data' => $notificationData,
                'read_at' => null,
            ]);

            Log::info("Note Notification stored in DB successfully for complaint: {$complaint->reference_number}");

        } catch (\Exception $e) {
            Log::error("Failed to store note notification in DB: " . $e->getMessage());
            return;
        }

        // 2. إرسال FCM في النهاية بأمان تام
        if (!empty($user->fcm_token)) {
            try {
                SendFcmNotificationJob::dispatch(
                    $user->fcm_token, 
                    $message, 
                    $title, 
                    $notificationData
                );
            } catch (\Exception $e) {
                Log::error("Failed to dispatch FCM Note Job: " . $e->getMessage());
            }
        }
    }
}