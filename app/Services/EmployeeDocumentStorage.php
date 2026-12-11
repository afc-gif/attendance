<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeeDocumentStorage
{
    /** Store a private document using the verified temporary-file pattern used for passport photos. */
    public function store(Employee $employee, UploadedFile $file, string $type, string $field): string
    {
        $path = $file->getPathname();

        if (! $file->isValid() || blank($path) || ! is_file($path) || ! is_readable($path)) {
            Log::warning('HR employee document upload temporary file unavailable', [
                'employee_id' => $employee->employee_id,
                'document_type' => $type,
                'upload_error' => $file->getError(),
            ]);

            throw ValidationException::withMessages([
                $field => 'The upload failed. Please select the file again and retry.',
            ]);
        }

        $extensions = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];
        $mime = $file->getMimeType();

        if (! isset($extensions[$mime])) {
            throw ValidationException::withMessages([
                $field => 'The document must be a PDF, JPG or PNG file.',
            ]);
        }

        $folder = Str::slug($type) ?: 'other';
        $storedPath = Storage::disk('local')->putFileAs(
            'hr/employees/'.$employee->employee_id.'/documents/'.$folder,
            $path,
            Str::uuid()->toString().'.'.$extensions[$mime]
        );

        if (! $storedPath) {
            throw new \RuntimeException('Unable to store employee document.');
        }

        return $storedPath;
    }
}
