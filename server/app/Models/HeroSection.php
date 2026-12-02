<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HeroSection extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['show_starting_price' => 'boolean', 'is_active' => 'boolean'];

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'badge_text' => null,
            // 'badge_text' => 'اطلب قبل [التاريخ]',
            'title' => "أضحية العيد من مزرعتنا\nلحد باب بيتك",
            'subtitle' => 'كل أضحية بصورتها الحقيقية ووزنها وسعرها. والدفع عند الاستلام.',
            'cta_label' => 'اختار أضحيتك',
            'cta_href' => '#popular',
            'show_starting_price' => true,
            'is_active' => true,
        ]);
    }
}
