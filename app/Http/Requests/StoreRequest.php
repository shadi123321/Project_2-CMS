<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    /**
     * تحديد ما إذا كان المستخدم مخولاً لإجراء هذا الطلب.
     */
    public function authorize(): bool
    {
        return true; // يمكنك ربطها بـ Policy مستقبلاً إذا أردت
    }

    /**
     * قواعد التحقق الخاصة بإنشاء شكوى جديدة.
     */
    public function rules(): array
    {
        return [
            'title'             => 'required|string|max:255',
            'complaint_type_id' => 'required|exists:complaint_types,id',
            'description'       => 'required|string',
            'is_anonymous'      => 'sometimes|boolean',
            'attachments'       => 'nullable|array|max:5',
            'attachments.*'     => 'file|mimes:png,jpg,jpeg,pdf,docx|max:5120',
        ];
    }
}