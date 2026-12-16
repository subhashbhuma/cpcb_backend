<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicTenderResource extends JsonResource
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
            'division'=>$this->division?->title,
            'division_hi'=>$this->division?->title_hi,
            'publish_date' => $this->publish_date,
            'updated_at'   => $this->updated_at,
            'issuing_authority' => $this->issuing_authority,
            'issuing_authority_hi' => $this->issuing_authority_hi,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'file_path_en' => $this->file_path_en,
            'file_path_hi' => $this->file_path_hi,
            'corrigendumns' => PublicCorrigendumResource::collection($this->whenLoaded('corrigendumns')),
        ];
    }
}
