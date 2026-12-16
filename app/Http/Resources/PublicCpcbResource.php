<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicCpcbResource extends JsonResource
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
            'title'        => PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'     => PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'publish_date' => $this->publish_date,
            'division_id'  => $this->division_id,
            'division'     => $this->division ? [
                'id' => $this->division->id,
                'title' => $this->division->title,
                'title_hi' => $this->division->title_hi,
            ] : null,
            'updated_at'   => $this->updated_at,
            'publish_remark' => $this->publish_remark,
            'file_detail_en' => getFileMeta($this->file_url),
            'file_detail_hi' => getFileMeta($this->file_url_hi),
            'file_path_en' => $this->file_path_en,
            'file_path_hi' => $this->file_path_hi,
        ];
    }
}
