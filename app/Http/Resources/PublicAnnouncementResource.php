<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicAnnouncementResource extends JsonResource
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
        $isLink = strtolower((string) $this->file_or_link) === 'link';

        return [
            'title' => $isLink ? $this->title : PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi' => $isLink ? $this->title_hi : PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'published_date' => $this->published_date,
            'description' => $this->description,
            'description_hi' => $this->description_hi,
            'file_or_link' => $this->file_or_link,
            'file_path_en' => $fileEn,
            'file_path_hi' => $fileHi,
            'page_link' => $this->page_link,
        ];
    }


}
