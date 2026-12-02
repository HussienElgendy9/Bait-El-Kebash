<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalDocument extends Model
{
    protected $fillable = ['slug', 'title'];

    public function versions(): HasMany
    {
        return $this->hasMany(LegalDocumentVersion::class);
    }
}
