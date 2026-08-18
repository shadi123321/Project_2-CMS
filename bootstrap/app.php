<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\JwtMiddleware; // لاحظ حرف A كبير في App
use App\Http\Middleware\JwtAuthMiddleware2; // لاحظ حرف A كبير في App

use App\Http\Middleware\VerifiedMiddleware; // لاحظ حرف A كبير في App

use Spatie\Permission\Middleware\RoleMiddleware;
use \Illuminate\Routing\Middleware\ThrottleRequests; // ✅ جديد — لتفعيل Rate Limiting
use Spatie\Permission\Middlewares\PermissionMiddleware;
use Spatie\Permission\Middlewares\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
         $middleware->alias([
            'jwt' => JwtMiddleware::class,
                        'jwt2' => JwtAuthMiddleware2::class,

            'verify'=>VerifiedMiddleware::class,//new editing
      'role' =>  RoleMiddleware::class,
          'throttle' => ThrottleRequests::class, // ✅ جديد — فعّلناه حتى نقدر نستخدم throttle:اسم_الـ_limiter بأي Route

             //     'permission' => PermissionMiddleware::class,
                //  'role_or_permission' => RoleOrPermissionMiddleware::class,



        ]);

        // ============================================================
        // ✅ جديد — تطبيق حد الـ 10 طلبات/ثانية على كل مسارات الـ API
        // ============================================================
        // بنستخدم prepend حتى الفحص يصير أول شي قبل أي middleware ثاني
        // (jwt2, verified, role...الخ)، منطقياً هيك أصح: منرفض الطلب
        // الزايد بسرعة قبل ما نضيّع وقت بفحص التوكن أو الصلاحيات.
        // اسم الـ limiter "global-api" معرَّف بـ app/Providers/AppServiceProvider.php
        $middleware->api(prepend: [
            ThrottleRequests::class.':global-api',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
