<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TechnicalReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fileEn = $this->file_path_en;
        $fileHi = $this->file_path_hi ?: $fileEn;

        return [
            'subject' => $this->subjectArea?->title,
            'subject_hi' => $this->subjectArea?->title_hi,
            'division' => $this->division?->title,
            'division_hi' => $this->division?->title_hi,
            'title'        => PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'     => PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'release_date' => $this->release_date,
            'updated_at'   => $this->updated_at,
            'file_path_en' => $this->file_path_en,
            'file_path_hi' => $this->file_path_hi
        ];
    }
}
