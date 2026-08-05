<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Complaint extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'reference_number',
        'user_id',
        'is_anonymous',
        'sector_id',
        'complaint_type_id',
        'description',
        'status',
        'priority',
        'locked_by',
        'locked_at',
    ];

    protected $casts = [
        'is_anonymous' => 'boolean',
        'locked_at' => 'datetime',
        // ✅ جديد — تشفير تفاصيل الشكوى (description). العمود أصلاً TEXT
        // فما يحتاج توسيع. فك التشفير تلقائي شفّاف — أي كود يقرأ
        // $complaint->description (بما فيه showComplaint/indexByEntity
        // اللي زملاؤك شغّالين عليها بميزة الإشعارات) يشتغل بدون أي تغيير،
        // بيشوف النص الحقيقي واضح، التشفير موجود فقط بقاعدة البيانات.
        'description' => 'encrypted',
    ];

    /**
     * Complaint owner.
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Responsible sector.
     */
    public function sector()
    {
        return $this->belongsTo(Sector::class, 'sector_id', 'sector_id');
    }

    /**
     * Complaint type.
     */
    public function complaintType()
    {
        return $this->belongsTo(
            ComplaintType::class,
            'complaint_type_id',
            'id'
        );
    }

    /**
     * Employee who locked the complaint.
     */
    public function lockedBy()
    {
        return $this->belongsTo(User::class, 'locked_by', 'id');
    }

    /**
     * Complaint attachments.
     */
    public function attachments()
    {
        return $this->hasMany(
            ComplaintAttachment::class,
            'complaint_id',
            'id'
        );
    }

    /**
     * Complaint status history.
     */
    public function histories()
    {
        return $this->hasMany(
            ComplaintStatusHistory::class,
            'complaint_id',
            'id'
        );
    }
}