<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicCorrigendumResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fileEn = $this->public_file_path_en;
        $fileHi = $this->public_file_path_hi ?: $fileEn;

        return [
            'title'       => PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'    => PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'file_path'   => $this->public_file_path_en,      // accessor or attribute
            'file_path_hi' => $this->public_file_path_hi,   // accessor or attribute
        ];
    }
}
