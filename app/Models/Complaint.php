<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Complaint extends Model
{
    use HasFactory;

    protected $primaryKey = 'id';

    protected $fillable = [
            'title',
        'reference_number',
        'user_id',
        'is_anonymous',
        'sector_id',
        'complaint_type_id',
         'description',
        'status',
    ];

    /*
    |----------------------------
    | Relations
    |----------------------------
    */

    // صاحب الشكوى (طالب)
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    // القطاع المسؤول
    public function sector()
    {
        return $this->belongsTo(Sector::class, 'sector_id', 'sector_id');
    }

    // نوع الشكوى
    public function complaintType()
    {
        return $this->belongsTo(ComplaintType::class);
    }

    // المرفقات
    public function attachments()
    {
        return $this->hasMany(ComplaintAttachment::class, 'complaint_id', 'id');
    }

    // (اختياري) سجل التغييرات
    public function histories()
    {
        return $this->hasMany(ComplaintStatusHistory::class, 'complaint_id', 'complaint_id');
    }
}