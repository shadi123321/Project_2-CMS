<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\BroadcastMessage;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class ComplaintStatusUpdated extends Notification
{
    use Queueable;

    public $complaint;

    public function __construct($complaint)
    {
        $this->complaint = $complaint;
    }

    // 🔔 أضفنا FcmChannel::class ليقوم لارافيل بتوجيهه لبرداية الجوال عبر الفايربيس
    public function via($notifiable)
    {
        return ['database', 'broadcast', FcmChannel::class];
    }

    // الإشعار في جدول notifications (ليظهر بداخل شاشة الإشعارات بالتطبيق)
    public function toDatabase($notifiable)
    {
        return [
            'complaint_id' => $this->complaint->id,
            'status'       => $this->complaint->status,
            'message'      => "تم تغيير حالة الشكوى رقم {$this->complaint->reference_number} إلى {$this->complaint->status}"
        ];
    }

    // الإشعار عبر Pusher real-time
    public function toBroadcast($notifiable)
    {
        return new BroadcastMessage([
            'complaint_id' => $this->complaint->id,
            'status'       => $this->complaint->status,
            'message'      => "تم تغيير حالة الشكوى رقم {$this->complaint->reference_number} إلى {$this->complaint->status}"
        ]);
    }

    // 🚀 دالة البناء المخصصة لإرسال إشعار الـ Push لبرداية الجوال (FCM)
    public function toFcm($notifiable)
    {
        return FcmMessage::create()
            ->setNotification(FcmNotification::create()
                ->setTitle('تحديث حالة الشكوى')
                ->setBody("تم تغيير حالة الشكوى رقم {$this->complaint->reference_number} إلى {$this->complaint->status}"))
            ->setData([
                'complaint_id' => (string) $this->complaint->id,
                'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
            ]);
    }
}