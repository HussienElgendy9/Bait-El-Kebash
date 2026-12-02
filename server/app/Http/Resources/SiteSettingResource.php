<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
// use Illuminate\Support\Facades\Storage;

class SiteSettingResource extends JsonResource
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
            'brand_name' => $this->brand_name,
            'logo_url' => $this->logo ? asset('storage/' . $this->logo) : null,
            // 'logo_url' => $this->logo ? Storage::disk('public')->url($this->logo) : null,
            'footer_tagline' => $this->footer_tagline,
            'phone' => $this->phone,
            'address' => $this->address,
            'hours_days' => $this->hours_days,
            'hours_time' => $this->hours_time,
            'whatsapp_number' => $this->whatsapp_number,
            'whatsapp_url' => $this->whatsapp_number ? "https://wa.me/{$this->whatsapp_number}" : null,
            'instapay_destination' => $this->instapay_destination,
            'instapay_recipient_name' => $this->instapay_recipient_name,
            'vodafone_cash_number' => $this->vodafone_cash_number,
            'vodafone_cash_recipient_name' => $this->vodafone_cash_recipient_name,
            'payment_instructions' => $this->payment_instructions,
        ];
    }
}
