<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
|==========================================================================
| AuditLog Model
|==========================================================================
| يمثّل سجلاً واحداً في جدول التدقيق (audit_logs).
| يُستخدم حصرياً من AdminController — لا يلمسه أي كنترولر آخر،
| تطبيقاً لقاعدة "Admin فقط يطلع على Audit Logs" (FR-10).
|==========================================================================
*/
class AuditLog extends Model
{
    public $timestamps = false; // created_at فقط، يُضبط تلقائياً عبر useCurrent()

    protected $fillable = [
        'actor_id',
        'action',
        'subject_type',
        'subject_id',
        'description',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * دالة مساعدة لتسجيل عملية تدقيق بسطر واحد من أي مكان في النظام.
     * مثال: AuditLog::record(auth()->id(), 'updated', 'users', $user->id, "Changed role to manager");
     */
    public static function record(
        int $actorId,
        string $action,
        string $subjectType,
        ?int $subjectId,
        ?string $description = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): self {
        return self::create([
            'actor_id'     => $actorId,
            'action'       => $action,
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'description'  => $description,
            'old_values'   => $oldValues,
            'new_values'   => $newValues,
        ]);
    }
}
