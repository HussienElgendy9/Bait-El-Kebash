<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    //
    protected $fillable = [
        'user_id',
        'status',
        'total_price',
        'phone_number',
        'address',
        'notes',
        'payment_method',
        'payment_status',
        'payment_reference',
        'payment_submitted_at',
        'payment_verified_at',
        'payment_verified_by',
        'cancellation_policy_version_id',
        'cancellation_policy_accepted_at',
    ];
    public function orderItems(){
        return $this->hasMany(OrderItem::class);
    }
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
