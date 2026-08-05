<?php

namespace App\Services;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use App\Services\EmailVerificationService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
class AuthService
{
    protected EmailVerificationService $verification;
    public function __construct(EmailVerificationService $verification)
    {
        $this->verification = $verification;
    }

    /* =========================
       Register Citizen
    ========================== */
    public function registerUser(array $data): array
    {
        $user = User::create([
            'name'              => $data['name'],
            'email'             => $data['email'],
            'password'          => Hash::make($data['password']),
            'email_verified_at' => null,
        ]);

        $user->assignRole('citizen');

        // Send verification code
        $this->verification->sendCode($user);

        try {
            $token = JWTAuth::fromUser($user);
        } catch (JWTException $e) {
            throw new \Exception('Could not create token');
        }

        return [
            'user'  => $user,
            'token' => $token
        ];
    }
 
 public function loginUser(array $data): array
{
    $email    = trim($data['email']);
    $password = $data['password'];

    $rateKey       = 'login-attempts:' . $email;
    $maxAttempts   = 5;
    $decaySeconds  = 15 * 60; // 15 دقيقة

    /* ---------- Cache & Fetch User ---------- */
    // جلب المستخدم أولاً حتى نتمكن من استخدام بياناته في حال تجاوز المحاولات
 $cacheKey = "auth:user:{$email}";

$user = Cache::remember($cacheKey, 300, function () use ($email) {
    return User::where('email', $email)->first();
});

    /* ---------- Rate Limiter Check ---------- */
    if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
        return [
            'status'  => 'rate_limited',
            'user'    => $user, // نمرر المستخدم الآن بأمان لأنه متوفر
            'seconds' => RateLimiter::availableIn($rateKey)
        ];
    }
    /* ---------- Credentials Check ---------- */
    if (!$user || !Hash::check($password, $user->password)) {
        RateLimiter::hit($rateKey, $decaySeconds);

        return [
            'status'        => 'invalid_credentials',
            'attempts_left' => max(0, $maxAttempts - RateLimiter::attempts($rateKey))
        ];
    }

    // تنظيف المحاولات عند نجاح البيانات
    RateLimiter::clear($rateKey);

    /* ---------- Generate JWT Token ---------- */
    try {
        $token = JWTAuth::fromUser($user);
        $expiresIn = auth('api')->factory()->getTTL() * 60; // وقت الصلاحية الفعلي بالثواني
    } catch (JWTException $e) {
        throw new \Exception('Could not create token');
    }

    /* ---------- Check Email Verification ---------- */
    // ✅ رمز التحقق (OTP) مطلوب فقط لحساب الأدمن — الموظف والنائب يدخلوا
    // مباشرة بدون أي طلب تحقق إيميل، بغض النظر عن قيمة email_verified_at.
    $requiresVerification = $user->hasRole('admin');

    if ($requiresVerification && is_null($user->email_verified_at)) {
        // إرسال كود التفعيل بشكل آمن
        try {
            // ⚠️ إصلاح جذري — هذا السطر كان مُعلَّقاً (تعليق //) بينما
            // الشرط فوقه (email_not_verified) يضل فعّال! يعني أي حساب
            // غير موثّق كان يوصل لصفحة "Check your email" دائماً، لكن ولا
            // كود يتولّد أو يُرسَل أبداً بأول محاولة دخول — الحساب يضل
            // عالق نهائياً على تلك الصفحة بلا أي كود فعلي وصله (لحد ما
            // يضغط "Resend code" يدوياً بنفسه).
            $this->verification->sendCode($user);
        } catch (\Exception $e) {
            // سجل الخطأ إذا فشل إرسال الإيميل حتى لا يتوقف التطبيق بالكامل عن العمل
            Log::error("Failed to send verification code to {$user->email}: " . $e->getMessage());
        }

        return [
            'status'            => 'email_not_verified',
            'user'              => $user,
            'token'             => $token,
            'expires_in'        => $expiresIn
        ];
    }

    /* ---------- Success Login ---------- */
    return [
        'status'            => 'success',
        'user'              => $user,
        'token'             => $token,
        'expires_in'        => $expiresIn
    ];
}
}