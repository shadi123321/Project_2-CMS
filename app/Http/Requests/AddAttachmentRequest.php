<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'complaint_id' => 'required|exists:complaints,id',

            'attachments' => 'required|array|min:1|max:5',

            'attachments.*' =>
                'file|mimes:png,jpg,jpeg,pdf,docx|max:5120',
        ];
    }
}