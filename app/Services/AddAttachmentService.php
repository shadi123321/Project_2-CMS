<?php

namespace App\Services ;

use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use Illuminate\Support\Str;

class AddAttachmentService
{
    public function upload(Complaint $complaint, array $files): Complaint
    {
        foreach ($files as $file) {

            $fileName =
                time() . '_' .
                Str::random(6) . '_' .
                $file->getClientOriginalName();

            $filePath = $file->storeAs(
                'complaints/attachments',
                $fileName,
                'public'
            );

            $mime = $file->getMimeType();

            $attachmentType =
                str_contains($mime, 'image')
                ? 'image'
                : (
                    str_contains($mime, 'video')
                    ? 'video'
                    : 'document'
                );

            ComplaintAttachment::create([
                'complaint_id' => $complaint->id,
                'file_path'    => $filePath,
                'file_name'    => $file->getClientOriginalName(),
                'file_type'    => $attachmentType,
            ]);
        }
        return $complaint->fresh()->load('attachments');
    }
}
