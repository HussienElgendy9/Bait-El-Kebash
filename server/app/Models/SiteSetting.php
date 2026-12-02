<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteSetting extends Model
{
    protected $guarded = ['id'];

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'brand_name' => 'بيت الكباش',
            'footer_tagline' => 'أضاحي من مزرعتنا لبيتك.',
        ]);
    }
}
