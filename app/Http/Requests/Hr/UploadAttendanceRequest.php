<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;

class UploadAttendanceRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'attendance.edit';
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:51200', 'extensions:mdb,dat,txt,csv']];
    }

    public function messages(): array
    {
        return ['file.extensions' => 'Choose att2000.mdb, the machine\'s .dat or .txt file, or a .csv file. Save an Excel file as CSV first.',
            'file.uploaded' => 'The file is larger than this server accepts ('.ini_get('upload_max_filesize').'). Ask for upload_max_filesize and post_max_size to be raised in the hosting panel.'];
    }
}
