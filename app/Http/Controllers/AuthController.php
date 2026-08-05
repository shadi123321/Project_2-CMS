<?php
namespace App\Http\Controllers;
use Illuminate\Support\Facades\Log;
  use Illuminate\Http\Request;
  use App\Models\User;
  use Illuminate\Support\Facades\Auth;
   use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
  use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
 
  use Illuminate\Support\Facades\Mail;
  use App\Services\EmailVerificationService;
  use App\Services\AuthService;
  use App\Http\Requests\RegisterRequest;
  use App\Http\Requests\LoginRequest;
class AuthController extends Controller
{
    protected $verification;
    protected $auth;
     public function __construct(EmailVerificationService $verification,AuthService $auth)
    {
        $this->verification = $verification;
        $this->auth=$auth;
    }
    /**
     * User Registration + Send Verification Code
     */
public function register(RegisterRequest $request)
{
    $result = $this->auth->registerUser($request->validated());

    return response()->json([
        'status' => 1,
        'message' => 'User registered successfully. Verification code sent to email.',
        'token' => $result['token'],
        'user_id' => $result['user']->id
    ], 201);
}
public function login(LoginRequest $request)
{
    $result = $this->auth->loginUser($request->validated());

    switch ($result['status']) {

        case 'rate_limited':
            $user = $result['user'];
            
            // نتحقق أولاً أن المستخدم موجود في قاعدة البيانات قبل إرسال الإيميل
            if ($user) {
                try {
                    $emailBody = "Dear {$user->name},\n\n"
                               . "You have exceeded the maximum number of login attempts. "
                               . "Please wait {$result['seconds']} seconds before trying again.";

                    Mail::raw($emailBody, function ($message) use ($user) {
                        $message->to($user->email)
                                ->subject('Login Attempt Limit Reached');
                    });
                } catch (\Exception $e) {
                    Log::error("Failed to send rate limit email to {$user->email}: " . $e->getMessage());
                }
            }
            return response()->json([
                'status' => 0,
                'message' => 'Too many login attempts. Try again in ' . $result['seconds'] . ' seconds.',
                'retry_after' => $result['seconds']
            ], 429);


        case 'invalid_credentials':
            return response()->json([
                'status' => 0,
                'message' => 'Invalid credentials.',
                'attempts_left' => $result['attempts_left'],
            ], 401);


        case 'email_not_verified':
            return response()->json([
                'status' => 2, // استخدام كود حالة مخصص يعبر عن الحاجة للتوثيق
                'message' => 'Email is not verified. A verification code has been sent.',
                'user_id' => $result['user']->id,
                 'token' => $result['token'],
                'expires_in' => $result['expires_in'],
                // ✅ إضافة احترازية — لم تكن موجودة هنا إطلاقاً من قبل، فكان
                // pending.role بجهة الـ React يصير undefined من هذي النقطة
                // بالذات، حتى قبل ما توصل مشكلة 'Role' الكبيرة بـ verifyEmail
                'role' => $result['user']->getRoleNames()->first(),
            ], 200);


        case 'success':
            return response()->json([
                'status' => 1,
                'message' => 'Login successful.',
                'token' => $result['token'],
                'expires_in' => $result['expires_in'],
                'user_id' => $result['user']->id,
                 'role' => $result['user']->getRoleNames()->first()
            ], 200);


        default:
            return response()->json([
                'status' => 0,
                'message' => 'Unknown error occurred.',
            ], 500);
    }
}
   public function verifyEmail(Request $request,  )
{
        $user =auth('api')->user();  // المستخدم الحالي عبر JWT

    $request->validate([
        'code' => 'required|integer',
    ]);

    // استخدم $id من الـ URL بدل $request->user_id
    $success = $this->verification->verifyCode( $request->code);

    if (!$success) {
        return response()->json([
            'status' => 0,
            'message' => 'Invalid or expired verification code.'
        ], 400);
    }

    return response()->json([
        'status' => 1,
        'message' => 'Email verified successfully.',
        // ⚠️ إصلاح جذري — كانت 'Role' بحرف R كبير! الـ React عندك يقرأ
        // res.data.role (بحرف صغير) بدالة verify() بـ AuthContext.jsx —
        // بما إن JavaScript حساس لحالة الأحرف بأسماء الخصائص، كان
        // res.data.role يرجع undefined دائماً، فيسقط الكود على
        // pending.role (وهو كمان undefined لأن استجابة login أصلاً ما
        // كانت ترجع role إطلاقاً بحالة email_not_verified). النتيجة:
        // user.role يصير undefined نهائياً بعد كل تحقق OTP، فتظهر رسالة
        // "Account role not recognized" حتى لو الدور صحيح 100% بقاعدة
        // البيانات. هذا بالضبط سبب مشكلة Amer.
        'role'=> $user->getRoleNames()->first()
    ]);
}
    public function resendCode( )
{
        // ⚠️ إصلاح جذري — auth('api')->user() كان يرجّع null بهاي النقطة
        // تحديداً (middleware jwt2 يتحقق من التوكن بنجاح لكن ما كان يسجّل
        // المستخدم رسمياً بنظام Auth بلارافيل) فيطيح بخطأ 500 "Call to a
        // member function on null". الحل: توثيق مباشر من التوكن، أوثق.
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (JWTException $e) {
            return response()->json(['message' => 'Invalid or expired token. Please login again.'], 401);
        }

        if (!$user) {
            return response()->json(['message' => 'Unauthorized user.'], 401);
        }

      if ($user->email_verified_at !== null) {
         return response()->json(['message' => 'Email already verified.'], 400);
    }

        $this->verification->sendCode($user);
        return response()->json([
            'message' => 'Verification code resent.',
            // ⚠️ إصلاح — نفس مشكلة verifyEmail (Role بحرف كبير بدل role)
            'role'=> $user->getRoleNames()->first()

            ]);
    }
    /**
     * ⚠️ إصلاح — كان الراوت GET /me مسجَّل بـ routes/api.php ويشاور على
     * AuthController::me()، لكن هذا الميثود ما كان موجوداً بالكونترولر
     * إطلاقاً — يعني كل استدعاء لـ /me كان يطيح بخطأ 500 "Call to
     * undefined method" بدل ما يرجّع رد. الـ React عندك يستدعي هذا
     * الرابط تلقائياً بالخلفية (AuthContext refreshUser) كل دقيقة وعند
     * كل focus للنافذة — كان بيفشل بصمت (catch فاضي بالـ React) فما كان
     * ظاهر كخطأ واضح بالواجهة، بس ميزة "تحديث الدور تلقائياً" كانت معطّلة
     * بالكامل بدون ما حدا يلاحظ.
     */
    public function me()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }

        return response()->json([
            'status' => true,
            'user_id' => $user->id,
            'role'    => $user->getRoleNames()->first(),
            'government_entity' => $user->sector_id,
        ]);
    }

    /**
     * Logout user
     */
   public function logout()
 {
    try {
        $user = Auth::user();
        JWTAuth::invalidate(JWTAuth::getToken());

        if ($user) {
            $user->email_verified_at = null;
            $user->save();
        }
    } catch (JWTException $e) {
        return response()->json(['error' => 'Failed to logout, please try again'], 500);
    }

    return response()->json(['message' => 'Successfully logged out',
    'role'=>$user->getRoleNames()->first()


]);
}


    /**
     * Refresh token
     */
    /*
    public function refresh()
    {
        try {
            $token = JWTAuth::parseToken()->refresh();

            return response()->json([
                'token' => $token,
                'expires_in' => auth('api')->factory()->getTTL() * 60
            ]);
        } catch (TokenExpiredException $e) {
            return response()->json(['error' => 'Token expired, please login again'], 401);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Could not refresh token'], 500);
        }
    }


    public function getUser()
    {
        try {
            $user = Auth::user();
            if (!$user) {
                return response()->json(['error' => 'User not found'], 404);
            }
            return response()->json($user);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Failed to fetch user profile'], 500);
        }
    }


    public function updateUser(Request $request)
    {
        try {
            $user = Auth::user();
            $user->update($request->only(['name', 'email']));
            return response()->json($user);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Failed to update user'], 500);
        }
    }
     */
}
