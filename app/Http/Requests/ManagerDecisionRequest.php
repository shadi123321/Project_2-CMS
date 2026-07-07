<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/*
|==========================================================================
| ⚠️ ملف كان مفقوداً بالكامل — الكونترولر (UserController::managerDecision)
| كان يستدعيه بـ type-hint (`ManagerDecisionRequest $request`) لكن الملف
| نفسه غير موجود إطلاقاً بمجلد Requests، فكان أي طلب لـ PUT /manager/decision
| يطيح بخطأ "Class ... does not exist" قبل ما يوصل حتى لجسم الدالة.
|==========================================================================
*/
class ManagerDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // التفويض الفعلي (role:manager) متكفّل فيه middleware الراوت أصلاً
        return true;
    }

    public function rules(): array
    {
        return [
            'reference_number' => 'required|string|exists:complaints,reference_number',
            'decision'         => 'required|in:resolved,return_to_employee',
            // نفس قاعدة الملاحظة الإلزامية المستخدمة بكل قرارات إغلاق/رفض
            // بالنظام (50 حرف كحد أدنى)، ومطابقة لما تفرضه الواجهة React
            // (MIN_NOTE_LENGTH = 50 بملف ManagerComplaintsPage.jsx)
            'note'             => 'required|string|min:50',
        ];
    }

    public function messages(): array
    {
        return [
            'note.min' => 'The final decision note must be at least 50 characters long.',
        ];
    }
}
