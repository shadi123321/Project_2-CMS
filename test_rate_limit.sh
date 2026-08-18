#!/bin/bash
# ============================================================
# اختبار الحد العام للطلبات (Rate Limiting) - 10 طلبات/ثانية
# ============================================================
# طريقة الاستخدام:
#   1. حط هالملف جوا مجلد المشروع (نفس مكان composer.json و artisan)
#   2. من Git Bash، بمجلد المشروع، شغّل:
#        bash test_rate_limit.sh
#   3. تقدر تشغّله كذا مرة براحتك، بدون أي تعديل يدوي كل مرة.
# ============================================================

# --- عدّل هالسطرين فقط لو مختلفين عندك ---
PROJECT_PATH="Project_2-CMS"
ENDPOINT="myComplaints"
# -------------------------------------------

BASE_URL="http://localhost/$PROJECT_PATH/public/api"

echo "==> جاري التأكد من وجود artisan بهالمجلد..."
if [ ! -f "artisan" ]; then
    echo "❌ ما لقيت ملف artisan هون. تأكد إنك شغّلت السكريبت من جوا مجلد المشروع نفسه."
    exit 1
fi

echo "==> جاري جلب توكن طالب جديد من قاعدة البيانات..."
TOKEN=$(php artisan tinker --execute='use App\Models\User; use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth; $u=User::role("student")->first(); echo JWTAuth::fromUser($u);' 2>/dev/null | tail -1)

if [ -z "$TOKEN" ]; then
    echo "❌ فشل جلب التوكن. تأكد إنه عندك مستخدم واحد على الأقل بدور student بقاعدة البيانات."
    exit 1
fi

echo "==> التوكن جاهز. جاري إرسال 15 طلب متزامن لـ: $BASE_URL/$ENDPOINT"
echo ""

seq 10 | xargs -P 10 -I{} sh -c "curl -s -o /dev/null -w '%{http_code}\n' -H 'Authorization: Bearer $TOKEN' '$BASE_URL/$ENDPOINT'" | sort | uniq -c

echo ""
echo "==> النتيجة المتوقعة: حوالي 10 نتائج 200 (أو أي رد طبيعي غير 429)، والباقي 429."
echo "==> لو طلعت كلها 200 بدون 429: فيه احتمال بسيط إن الطلبات ما وصلت بنفس اللحظة تماماً بسبب سرعة الجهاز/الشبكة - جرّب تشغّل السكريبت مرة كمان."
