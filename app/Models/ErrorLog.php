<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
|==========================================================================
| ✅ جديد — موديل ErrorLog، مصدر البيانات لواجهة تتبّع الأخطاء بلوحة الأدمن
|==========================================================================
*/
class ErrorLog extends Model
{
    protected $fillable = [
        'exception_class',
        'message',
        'file',
        'line',
        'trace',
        'method',
        'url',
        'status_code',
        'user_id',
        'is_resolved',
    ];

    protected $casts = [
        'is_resolved' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
