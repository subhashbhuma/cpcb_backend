<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicStudiesReportResource extends JsonResource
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
            'division'                => $this->division ? $this->division->title : null,
            'division_hi'             => $this->division ? $this->division->title_hi : null,
            'report_year'                => $this->report_year,
            'file_path_en'                => $this->file_path_en,
            'file_path_hi'             => $this->file_path_hi ?? $this->file_path_en,
        ];
    }
}
