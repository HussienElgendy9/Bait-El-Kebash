<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'address' => $this->address,
            'phone_number' => $this->phone_number,
            'total' => $this->total_price,
            // 'total' => $this->whenLoaded('orderItems', fn () => $this->orderItems->sum('price_snapshot')),
            'created_at' => $this->created_at,

            'user' => new UserResource($this->whenLoaded('user')),

            'order_items' => OrderItemResource::collection(
                $this->whenLoaded('orderItems')
            ),
            'notes' => $this->notes,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'payment_reference' => $this->payment_reference,
            'payment_submitted_at' => $this->payment_submitted_at,
            'payment_verified_by' => $this->when(
                in_array($request->user()?->role, ['admin', 'super_admin'], true),
                $this->payment_verified_by,
            ),
            'payment_verified_at' => $this->payment_verified_at,
        ];
    }
}
