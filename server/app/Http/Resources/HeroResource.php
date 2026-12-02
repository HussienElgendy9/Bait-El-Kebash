<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
// use Illuminate\Support\Facades\Storage;

class HeroResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // return parent::toArray($request);
        return [
            'badge_text' => $this->badge_text,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'cta_label' => $this->cta_label,
            'cta_href' => $this->cta_href,
            'image_url' => $this->image ? asset('storage/' . $this->image) : null,
            // 'image_url' => $this->image ? Storage::disk('public')->url($this->image_path) : null,
            'show_starting_price' => $this->show_starting_price,
            'is_active' => $this->is_active,
        ];
    }
}
