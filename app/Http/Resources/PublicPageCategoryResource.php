<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicPageCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $fileEn = $this->file_path_en;
        $fileHi = $this->file_path_hi ?: $fileEn;

        return [
            'title'                => PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'             => PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'file_path_en'         => $this->file_path_en,
            'file_path_hi'         => $this->file_path_hi,
        ];
    }
}
