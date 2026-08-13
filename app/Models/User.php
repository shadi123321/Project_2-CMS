<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'email',
        'university_id',
        'password',

        'Role_status',
        'is_active',
        'manager_rating',

        'academic_year',
        'specialization',

        'sector_id',
            'fcm_token',  
    ];

    /**
     * The attributes that should be hidden.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Attribute type casting.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            // ⚠️ password يبقى 'hashed' (bcrypt) مش 'encrypted' — هاد
            // الصح أمنياً وليس نقصاً: التجزئة (hashing) عملية أحادية
            // الاتجاه لا يمكن التراجع عنها أبداً، وهذا بالضبط المطلوب
            // لكلمات المرور (حتى نحن كمطورين ما نقدر نشوفها "بشكل واضح"،
            // ولا يجب). لو حوّلناها لـ 'encrypted' (قابلة لفك التشفير)
            // بيصير ده تراجع أمني خطير، مش تحسين. التشفير القابل للعكس
            // مخصص لبيانات لازم تُعرض لاحقاً بشكلها الأصلي — كلمة
            // المرور مش من هذا النوع بتاتاً.
            'password'           => 'hashed',
            'is_active'          => 'boolean',
            'manager_rating'     => 'integer',
            // ✅ جديد — تشفير الرقم الجامعي والسنة الدراسية (AES-256-CBC
            // + HMAC-SHA256 عبر Laravel الأصلي، نفس آلية 'encrypted' لكل
            // حقل تاني بالمشروع). فك التشفير تلقائي شفّاف عند القراءة —
            // أي كود موجود يقرأ $user->university_id أو
            // $user->academic_year يشتغل بالضبط متل ما كان، بيشوف القيمة
            // الحقيقية واضحة، والتشفير موجود فقط بقاعدة البيانات.
            //
            // ⚠️ تنبيه مهم — university_id كان عليه قيد UNIQUE بقاعدة
            // البيانات. التشفير غير الحتمي (IV عشوائي بكل عملية) يعني نفس
            // الرقم بينتج قيمة مشفّرة مختلفة كل مرة، فقيد UNIQUE على
            // العمود صار عديم الفائدة فعلياً (ما بيقدر يكتشف تكرار
            // حقيقي). أزلته بالـ migration المرفقة — راجع القسم اللي
            // شرحته بالرسالة عن كيفية الحفاظ على التفرّد لو احتجته لاحقاً
            // (blind index).
            'university_id'      => 'encrypted',
            // ⚠️ تنبيه — كانت int (unsignedTinyInteger)، هلق بترجع كنص
            // بعد فك التشفير (مثلاً "3" مش 3) لأن كاست 'encrypted' ما بيقدر
            // يحافظ على النوع الرقمي الأصلي. تأكد الواجهة تتعامل معها كنص.
            'academic_year'      => 'encrypted',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | JWT Authentication
    |--------------------------------------------------------------------------
    */

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Sector assigned to the employee.
     */
    public function sector()
    {
        return $this->belongsTo(
            Sector::class,
            'sector_id',
            'sector_id'
        );
    }

    /**
     * Complaints submitted by this user.
     */
    public function complaints()
    {
        return $this->hasMany(
            Complaint::class,
            'user_id',
            'id'
        );
    }

    /**
     * Complaints currently locked by this employee.
     */
    public function lockedComplaints()
    {
        return $this->hasMany(
            Complaint::class,
            'locked_by',
            'id'
        );
    }


    //////////////////////////////////////////////////
    /**
     * تحديد حقل FCM Token لخدمة الإشعارات
     */
    public function routeNotificationForFcm()
    {
        return $this->fcm_token;
    }
}