<?php

namespace App\Traits;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait FileUploadTrait
{
    public function uploadFile($file, $folder)
    {
        if ($file) {

            // Check and create folder if it does not exist
            if (!Storage::disk('public')->exists($folder)) {
                Storage::disk('public')->makeDirectory($folder);
            }

            $originalName = $file->getClientOriginalName();
            $mimeType = $file->getMimeType();
            $size = $file->getSize();

            $fileName = Str::random(20) . '.' . $file->getClientOriginalExtension();

            // Store file
            $filePath = $file->storeAs($folder, $fileName, 'public');

            return [
                'file_name' => $fileName,
                'file_path' => $filePath,
                'original_name' => $originalName,
                'mime_type' => $mimeType,
                'size' => $size
            ];
        }
    }
}
