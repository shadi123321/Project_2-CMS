
  <?php
   use App\Http\Controllers\AuthController;
   use App\Http\Controllers\UserController;
   use App\Http\Controllers\StudentController;
   use App\Http\Controllers\AdminController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SystemAdminController;
use App\Http\Controllers\ErrorLogController;
use App\Http\Controllers\BackupController;
    use Illuminate\Support\Facades\Route;
   use App\Http\Middleware\JwtMiddleware;
 Route::get('/', function () {
    return response()->json(['message' => 'Hello world!']);
    });
  // ✅ جديد — throttle:login هو limiter مخصص (5 محاولات/دقيقة لكل إيميل+IP)
  // معرَّف بـ app/Providers/AppServiceProvider.php لحماية الحسابات من bruteforce
  // (بالإضافة للحد العام 10 طلبات/ثانية المطبّق تلقائياً على كل الـ API)
  Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:login');
  Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::middleware('jwt2')->group(function () {
    Route::post('/verifyEmail', [AuthController::class, 'verifyEmail']);
    Route::get('/resendCode', [AuthController::class, 'resendCode']);
    Route::post('/logout', [AuthController::class, 'logout']);
  });

   Route::middleware(['jwt2', 'verified', 'role:employee'])->group(function () {
        //Route::middleware([JwtMiddleware::class,'role:employee'/*, 'throttle:60,1' */])->group(function () {
        Route::get('/indexByEntity', [UserController::class, 'indexByEntity']);
         Route::post('/EmployeeAddNote', [UserController::class, 'EmployeeAddNote']);
        Route::put('/changeStatus', [UserController::class, 'changeStatus']);
        Route::get('/showComplaint/{reference_number}', [UserController::class, 'showComplaint']);
            Route::get('/myColleagues', [UserController::class, 'myColleagues']);
      Route::put('/setPriority', [UserController::class, 'setPriority']);
    Route::put('/lockComplaint', [UserController::class, 'lockComplaint']);
    Route::put('/renewLock', [UserController::class, 'renewLock']);
    Route::put('/releaseLock', [UserController::class, 'releaseLock']);
    Route::put('/transferToColleague', [UserController::class, 'transferToColleague']);

          });


Route::middleware(['jwt2', 'verified', 'role:student'])->group(function () {

        Route::get('/complaintsStatusCount', [StudentController::class, 'complaintsStatusCount']);//done
        Route::post('/store', [StudentController::class, 'store']);//done
        Route::get('/myComplaintAtt', [StudentController::class, 'myComplaintAtt']);//done
        Route::get('/myComplaints', [StudentController::class, 'myComplaints']);//done
        Route::post('/addAttachment', [StudentController::class, 'addAttachment']); //done
        Route::get('profile', [StudentController::class, 'profile']);//done
        Route::get('showComplaint', [StudentController::class, 'showComplaint']);
        Route::get('/show/{id}', [StudentController::class, 'show']);
        Route::get('/Latest5Complains', [StudentController::class, 'Latest5Complains']);

        Route::get('/all_Notification', [NotificationController::class, 'all_Notification']); // جلب كل الإشعارات والعداد
    Route::get('/select_Notification/{id}', [NotificationController::class, 'select_Notification']); // تحديد إشعار كمقروء
    Route::delete('/delete_notification/{id}', [NotificationController::class, 'delete_notification']); // حذف إشعار محدد
    Route::delete('/delete_all', [NotificationController::class, 'delete_all']); // حذف جميع الإشعارات
       Route::post('update-fcm-token', [StudentController::class, 'updateFcmToken']);

});

Route::middleware(['jwt2', 'verified', 'role:admin'])->group(function () {

   Route::post('/storeStudent', [AdminController::class, 'storeStudent']);//done
   Route::post('/storeEmployee', [AdminController::class, 'storeEmployee']);//done
   Route::get('/showEmployee/{id}', [AdminController::class, 'showEmployee']);
   Route::get('/indexEmployees', [AdminController::class, 'indexEmployees']);
   Route::put('/updateEmployee/{id}', [AdminController::class, 'updateEmployee']);
   Route::delete('/deleteEmployee/{id}', [AdminController::class, 'deleteEmployee']);
   ////////
   Route::get('/governments', [AdminController::class, 'indexGovernment']);
   Route::get('/complaints', [UserController::class, 'complaints']);
   Route::put('/changeStatus', [UserController::class, 'changeStatus']);
   Route::get('/showComplaint/{reference_number}', [UserController::class, 'showComplaint']);
   Route::get('MonitoringComplains', [AdminController::class, 'MonitoringComplains']);
   Route::get('/statistics', [AdminController::class, 'statistics']);
   Route::post('/search', [AdminController::class, 'search']);
   Route::delete('/deleteGovernmentEntity/{id}', [AdminController::class, 'deleteGovernmentEntity']);
   Route::post('/addGovernmentEntity', [AdminController::class, 'addGovernmentEntity']);
   Route::get('/reports/complaints/daily/pdf', [AdminController::class, 'MonitoringComplainsDailyPDF']);
  });




  ////

Route::middleware(['jwt', 'verified'])->group(function () {
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'getNotifications']);
    Route::get('/me', [AuthController::class, 'me']);
});

Route::middleware(['jwt', 'verified', 'role:admin|employee|manager'])->group(function () {
    Route::get('/showComplaint/{reference_number}', [UserController::class, 'showComplaint'])->where('reference_number', '[^/]+');
});

Route::middleware(['jwt', 'verified', 'role:admin|employee'])->group(function () {
    Route::put('/changeStatus', [UserController::class, 'changeStatus']);
});

Route::middleware(['jwt', 'verified', 'role:manager'])->group(function () {
    Route::get('/manager/complaints', [UserController::class, 'forwardedComplaints']);
    Route::put('/manager/decision', [UserController::class, 'managerDecision']);
    Route::get('/manager/all-complaints', [UserController::class, 'complaints']);
    Route::get('/manager/monitoring', [AdminController::class, 'MonitoringComplains']);
    Route::get('/manager/reports/daily/pdf', [AdminController::class, 'MonitoringComplainsDailyPDF']);
    Route::get('/manager/employees', [AdminController::class, 'indexEmployees']);
    Route::get('/manager/employees/{id}', [AdminController::class, 'showEmployee']);
    Route::get('/manager/employee-performance', [AdminController::class, 'employeePerformance']);
    Route::put('/manager/employees/{id}/rating', [AdminController::class, 'rateEmployee']);
});

Route::middleware(['jwt', 'verified', 'role:admin'])->group(function () {
    Route::get('/statistics', [AdminController::class, 'statistics']);
    Route::get('/indexEmployees', [AdminController::class, 'indexEmployees']);
    Route::post('/storeEmployee', [AdminController::class, 'storeEmployee']);
    Route::put('/updateEmployee/{id}', [AdminController::class, 'updateEmployee']);
    Route::delete('/deleteEmployee/{id}', [AdminController::class, 'deleteEmployee']);
    Route::get('/governments', [AdminController::class, 'indexGovernment']);
    Route::post('/addGovernmentEntity', [AdminController::class, 'addGovernmentEntity']);
    Route::delete('/deleteGovernmentEntity/{id}', [AdminController::class, 'deleteGovernmentEntity']);
});

Route::middleware(['jwt', 'verified', 'role:admin'])
    ->prefix('admin')
    ->group(function () {
        Route::get('/users', [SystemAdminController::class, 'indexUsers']);
        Route::post('/users', [SystemAdminController::class, 'storeUser']);
        Route::put('/users/{id}/role', [SystemAdminController::class, 'updateUserRole']);
        Route::delete('/users/{id}', [SystemAdminController::class, 'destroyUser']);

        // ✅ جديد — واجهة تتبّع الأخطاء (Error Logs)
        Route::get('/error-logs', [ErrorLogController::class, 'index']);
        Route::get('/error-logs/{id}', [ErrorLogController::class, 'show']);
        Route::put('/error-logs/{id}/resolve', [ErrorLogController::class, 'markResolved']);
        Route::delete('/error-logs/{id}', [ErrorLogController::class, 'destroy']);
        Route::delete('/error-logs', [ErrorLogController::class, 'clear']);

        // ✅ جديد — النسخ الاحتياطي (Backup)
        Route::get('/backups', [BackupController::class, 'index']);
        Route::post('/backups', [BackupController::class, 'store']);
        Route::get('/backups/{filename}/download', [BackupController::class, 'download']);
        Route::delete('/backups/{filename}', [BackupController::class, 'destroy']);
    });
