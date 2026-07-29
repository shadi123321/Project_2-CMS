<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Auth;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    
      
   public function all_Notification()
{
                $user =auth('api')->user();  //current user jwt

    // جلب الإشعارات مرتبة من الأحدث للأقدم
    $notifications = $user->notifications()->latest()->get();

    if ($notifications->isEmpty()) {
        return response()->json([
             'all_notification' => []
        ], 200);
    }

  
    // إعادة تشكيل البيانات لتشمل فقط الحقول المطلوبة للتصميم
    $formattedNotifications = $notifications->map(function ($notification) {
        return [
            // المعرف مهم للواجهة الأمامية إذا أردت لاحقاً جعل الإشعار "مقروء"
            'id'         => $notification->id,
            
            // جلب العنوان والرسالة (حسب ملف الـ Migration الخاص بك)
            // استخدام Fallback للبحث في حقل data إذا كانت الأعمدة المباشرة فارغة
            'title'      => $notification->title ?? ($notification->data['title'] ?? 'إشعار جديد'),
            'message'    => $notification->message ?? ($notification->data['message'] ?? ''),
            
            // إرجاع الوقت بصيغة "منذ دقيقتين" لتطابق الصورة المرفقة
            'created_at' => $notification->created_at->diffForHumans(),
            
            // حقل مساعد للواجهة الأمامية لإظهار النقطة الحمراء (غير مقروء) أو إخفائها
            'is_read'    => $notification->read_at !== null,
        ];
    });

    return response()->json([
         'all_notification' => $formattedNotifications
    ], 200);
}
    /**
     * تحديد إشعار معين كمقروء عند الضغط عليه في الـ Notification Box
     */
    public function select_Notification($id)
    {
                    $user =auth('api')->user();  //current user jwt

        $notification = $user->notifications()->findOrFail($id);

        $notification->markAsRead();

        return response()->json([
            'status' => 200,
            'message' => 'Notification marked as read',
            'notification' => [
                'id' => $notification->id,
                'read_at' => $notification->read_at
            ]
        ], 200);
    }

    /**
     * حذف إشعار محدد من الصندوق
     */
    public function delete_notification(Request $request, $id)
    {
                    $user =auth('api')->user();  //current user jwt

        $notification =  $user->notifications()->findOrFail($id);
        $notification->delete();

        return response()->json([
            'status' => 200,
            'message' => 'Notification deleted successfully'
        ], 200);
    }

    /**
     * تفريغ صندوق الإشعارات بالكامل
     */
    public function delete_all( )
    {
             $user =auth('api')->user();  //current user jwt

    $user->notifications()->delete();

        return response()->json([
            'status' => 200,
            'message' => "All notifications deleted successfully"
        ], 200);
}
}
