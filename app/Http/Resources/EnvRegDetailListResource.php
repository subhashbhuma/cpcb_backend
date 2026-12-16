<?php

namespace App\Http\Resources;

use App\Services\PageFileMetaEnricher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnvRegDetailListResource extends JsonResource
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
            'id' => $this->id,
            'title'        => PageFileMetaEnricher::appendFileMeta($this->title, $fileEn),
            'title_hi'     => PageFileMetaEnricher::appendFileMeta($this->title_hi, $fileHi),
            'type'     => $this->type,
            'url'     => $this->url,
            'file_path_en' => $this->file_path_en,
            'file_path_hi' => $this->file_path_hi,
            'parent_id'     => $this->parent_id,
            'children'      => EnvRegDetailListResource::collection($this->whenLoaded('children')),
        ];
    }
}
