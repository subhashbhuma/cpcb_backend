<?php

namespace App\Http\Resources;

use App\Models\AdditionalLogo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SiteSettingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $additionalLogos = AdditionalLogo::where('is_published', 1)
            ->orderBy('id', 'asc')
            ->limit(3)
            ->get()
            ->values();

        $logo1 = $additionalLogos->get(0);
        $logo2 = $additionalLogos->get(1);
        $logo3 = $additionalLogos->get(2);

        return [
            'site_name' => $this->site_name,
            'site_name_hi' => $this->site_name_hi,
            'seo_keywords' => $this->seo_keywords,
            'seo_description' => $this->seo_description,

            'header_logo_path' => $this->header_logo_path,
            'header_img_1_path' => $logo1?->file_path ?? $this->header_img_1_path,
            'header_img_2_path' => $logo2?->file_path ?? $this->header_img_2_path,
            'header_img_3_path' => $logo3?->file_path ?? $this->header_img_3_path,
            'footer_logo_path' => $this->footer_logo_path,
            'favicon_path' => $this->favicon_path,

            'header_name_1' => $logo1?->title ?: $this->header_name_1,
            'header_name_1_hi' => $logo1?->title_hi ?: $this->header_name_1_hi,
            'header_url_1' => $logo1?->link ?? null,
            'header_name_2' => $logo2?->title ?: $this->header_name_2,
            'header_name_2_hi' => $logo2?->title_hi ?: $this->header_name_2_hi,
            'header_url_2' => $logo2?->link ?? null,
            'header_name_3' => $logo3?->title ?: $this->header_name_3,
            'header_name_3_hi' => $logo3?->title_hi ?: $this->header_name_3_hi,
            'header_url_3' => $logo3?->link ?? null,
            'site_address' => $this->site_address,
            'site_address_hi' => $this->site_address_hi,
            'disclaimer' => $this->disclaimer,
            'disclaimer_hi' => $this->disclaimer_hi,
            'copyright_text' => $this->copyright_text,
            'maintained_by_text' => $this->maintained_by_text,
            'maintained_by_text_hi' => $this->maintained_by_text_hi,
            'copyright_text_hi' => $this->copyright_text_hi,
        ];
    }
}
