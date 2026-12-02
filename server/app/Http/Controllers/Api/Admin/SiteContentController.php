<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Resources\HeroResource;
use App\Http\Resources\SiteSettingResource;
use App\Models\HeroSection;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class SiteContentController extends Controller
{
    public function show()
    {
        return Cache::rememberForever('site-content', fn () => [
            'data' => [
                'settings' => (new SiteSettingResource(SiteSetting::current()))->resolve(),
                'hero' => (new HeroResource(HeroSection::current()))->resolve(),
            ],
        ]);
    }
    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'brand_name' => ['sometimes', 'required', 'string', 'max:60'],
            'logo' => ['sometimes', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            // 'remove_logo' => ['boolean'],
            'footer_tagline' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:200'],
            'hours_days' => ['nullable', 'string', 'max:80'],
            'hours_time' => ['nullable', 'string', 'max:80'],
            'whatsapp_number' => ['nullable', 'regex:/^\d{8,15}$/'],
            'instapay_destination' => ['nullable', 'string', 'max:255'],
            'instapay_recipient_name' => ['nullable', 'string', 'max:255'],
            'vodafone_cash_number' => ['nullable', 'string', 'max:11'],
            'vodafone_cash_recipient_name' => ['nullable', 'string', 'max:255'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        if (empty($validated)) {
        return response()->json([
            'message' => 'At least one field must be provided for update.',
        ], 422);
    }

        $settings = SiteSetting::current();
        // unset($data['logo'], $data['remove_logo']);

        if ($request->hasFile('logo')) {
            if ($settings->logo) {
                Storage::disk('public')->delete($settings->logo);
            }
            $validated['logo'] = $request->file('logo')->store('branding', 'public');
        }

        $settings->update($validated);
        Cache::forget('site-content');


        return new SiteSettingResource($settings->fresh());

    }
    
     public function updateHero(Request $request)
    {
        $validated = $request->validate([
            'badge_text' => ['nullable', 'string', 'max:80'],
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'cta_label' => ['sometimes', 'required', 'string', 'max:40'],
            'cta_href' => ['sometimes', 'required', 'string', 'max:255', 'regex:/^(#|\/(?!\/)|https?:\/\/)/'],
            'image' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            // 'remove_image' => ['boolean'],
            'show_starting_price' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        if (empty($validated)) {
            return response()->json([
                'message' => 'At least one field must be provided for update.',
            ], 422);
        }

        $hero = HeroSection::current();
        // $oldImage = $hero->image;
        if ($request->hasFile('image')) {
            if ($hero->image) {
                Storage::disk('public')->delete($hero->image);
            }
            $validated['image'] = $request->file('image')->store('hero', 'public');
        }

        $hero->update($validated);
        Cache::forget('site-content');

        return new HeroResource($hero->fresh());
    }
}
