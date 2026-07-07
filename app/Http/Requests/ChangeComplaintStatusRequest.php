<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangeComplaintStatusRequest extends FormRequest
{
    public function authorize()
    {
        return true; // لاحقاً يمكنك ربطها بالـ Policy
    }

    public function rules()
    {
        return [
            'reference_number' => 'required|exists:complaints,reference_number',
            // ⚠️ إصلاح — 'forwarded' كانت ناقصة من هاي القائمة بالكامل!
            // زر "Escalate to Manager" بالواجهة يرسل status:'forwarded'
            // بالضبط، فكان أي محاولة تصعيد شكوى تُرفض فوراً بـ 422 "The
            // selected status is invalid" قبل ما توصل حتى لمنطق العمل
            'status'           => 'required|in:processing,new,resolved,rejected,forwarded',
            'note'             => 'nullable|string',
         //   'user_id'          => 'required|exists:users,id'
        ];
      
    }
    public function messages()
    {
        return [
            'reference_number.exists' => 'complain not found',
        ];
    }
}
