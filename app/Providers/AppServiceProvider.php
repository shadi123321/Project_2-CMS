<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Log\Events\MessageLogged;
use App\Models\ErrorLog;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ✅ جديد — تسجيل كل خطأ (Exception) بقاعدة البيانات تلقائياً،
        // لتغذية واجهة "تتبّع الأخطاء" بلوحة الأدمن.
        //
        // ليش عبر MessageLogged (event) مو عبر bootstrap/app.php أو
        // app/Exceptions/Handler.php مباشرة؟ لأنه المشروع ما وصلني فيه
        // أي من الملفين (على الأغلب مستثنيين من الرفع عندك)، وأي تعديل
        // أعمله عليهم بشكل تخميني ممكن يتعارض مع محتواهم الفعلي عندك.
        // MessageLogged بالمقابل مستقل تماماً عن نسخة لارافيل أو طريقة
        // تسجيل الاستثناءات المستخدمة — لارافيل يستدعيه تلقائياً كل مرة
        // يُكتب فيها أي شيء بالـ log (وهذا يشمل كل استثناء غير معالَج،
        // لأن معالج الأخطاء الافتراضي بلارافيل يستدعي report() ثم
        // Log::error() بالخلف تلقائياً) — فيشتغل بدون أي تعديل على
        // ملفاتك الأساسية إطلاقاً.
        $this->app['events']->listen(MessageLogged::class, function (MessageLogged $event) {

            // نهتم فقط بمستويات الخطأ الحقيقية، مو أي سطر log عادي
            // (info/debug/notice ما إلها داعي تتكدّس بجدول الأخطاء)
            if (!in_array($event->level, ['error', 'critical', 'emergency'], true)) {
                return;
            }

            // لارافيل يحط الـ Exception الفعلي بمفتاح 'exception' بالـ
            // context تلقائياً وقت الإبلاغ عن استثناء غير معالَج
            $exception = $event->context['exception'] ?? null;

            try {
                if ($exception instanceof Throwable) {
                    ErrorLog::create([
                        'exception_class' => get_class($exception),
                        'message'         => mb_substr($exception->getMessage(), 0, 2000),
                        'file'            => $exception->getFile(),
                        'line'            => $exception->getLine(),
                        // نقصّ الـ trace لأول 8000 حرف — كافي لأي تشخيص
                        // عملي، وما بيخلي الجدول يتضخّم بلا داعي
                        'trace'           => mb_substr($exception->getTraceAsString(), 0, 8000),
                        'method'          => request()?->method(),
                        'url'             => request()?->fullUrl(),
                        'status_code'     => method_exists($exception, 'getStatusCode')
                                                ? $exception->getStatusCode()
                                                : null,
                        'user_id'         => auth()->id(),
                    ]);
                } else {
                    // خطأ من نوع Log::error('نص عادي') بدون exception حقيقي
                    ErrorLog::create([
                        'exception_class' => 'LogMessage',
                        'message'         => mb_substr($event->message, 0, 2000),
                        'method'          => request()?->method(),
                        'url'             => request()?->fullUrl(),
                        'user_id'         => auth()->id(),
                    ]);
                }
            } catch (Throwable $loggingFailure) {
                // ⚠️ حاسم — لا تسمح أبداً لفشل تسجيل الخطأ نفسه (مثلاً
                // قاعدة البيانات غير متاحة) إنه يرمي استثناء جديد، لأن
                // هذا ممكن يسبب حلقة لا نهائية (خطأ يسجّل خطأ يسجّل خطأ...)
            }
        });
    }
}
