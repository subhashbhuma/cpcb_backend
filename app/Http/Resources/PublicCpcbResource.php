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
        $fileOrLink = $this->file_or_link ?: 'file';
        $isLink = strtolower((string) $fileOrLink) === 'link';
        $fileEn = $isLink ? null : $this->file_path_en;
        $fileHi = $isLink ? null : ($this->file_path_hi ?: $fileEn);

        return [
            'title'        => $isLink ? $this->title : PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'     => $isLink ? $this->title_hi : PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'publish_date' => $this->publish_date,
            'division_id'  => $this->division_id,
            'division'     => $this->division ? [
                'id' => $this->division->id,
                'title' => $this->division->title,
                'title_hi' => $this->division->title_hi,
            ] : null,
            'updated_at'   => $this->updated_at,
            'publish_remark' => $this->publish_remark,
            'file_or_link' => $fileOrLink,
            'url'          => $isLink ? $this->url : null,
            'file_detail_en' => (!$isLink && $this->file_name) ? getFileMeta($this->file_url) : null,
            'file_detail_hi' => (!$isLink && $this->file_name_hi) ? getFileMeta($this->file_url_hi) : null,
            'file_path_en' => $fileEn,
            'file_path_hi' => $isLink ? null : $this->file_path_hi,
        ];
    }
}
