<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicNgtCourtCaseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fileEn = $this->file_name ? $this->file_path_en : null;
        $fileHi = $this->file_name_hi ? $this->file_path_hi : $fileEn;

        return [
            'title'        => PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'     => PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'type'        => $this->type,
            'type_hi'     => $this->type_hi,
            'qa_number'        => $this->qa_number,
            'qa_number_hi'     => $this->qa_number_hi,
            'publish_date' => $this->publish_date,
            'updated_at'   => $this->updated_at,
            'file_path_en' => $fileEn,
            'file_path_hi' => $fileHi,
        ];
    }
}
