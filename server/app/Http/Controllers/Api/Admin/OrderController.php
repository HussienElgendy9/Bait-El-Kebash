<?php

namespace App\Http\Controllers\Api\Admin;

use App\Models\Order;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use Illuminate\Support\Facades\DB;

use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // $orders = Order::all();
        // $orders = Order::with('user')->get();
        // $orders = Order::with('user')->latest()->paginate(10);

         $request->validate([
            'status' => ['nullable', 'in:pending,processing,completed,cancelled'],
        ]);
        $query = Order::with([
            'user',
            'orderItems.product',
        ]);
        if($request->status){
            $query->where('status', $request->status);
        }
        if($request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
            $q->where('id', $search)
              ->orWhereHas('user', function ($u) use ($search) {
                  $u->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
                });
            });
        }
        $orders = $query->latest()->paginate(10);
        return OrderResource::collection($orders);
        // return response()->json([
        //     'orders' => $orders,
        // ]);
    }
    public function show(Order $order){
        $order->load([
            'user',
            'orderItems.product',
            ]);
            return new OrderResource($order);
        // return response()->json([
        //     'order' => $order,
        // ]);
    }
    public function update(Request $request, Order $order){
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,processing,completed,cancelled'],
        ]);

        // $currentStatus = $order->status;
        $newStatus = $validated['status'];

        $allowedTransitions = [
            'pending' => ['processing', 'cancelled'],
            'processing' => ['completed', 'cancelled'],
            'completed' => [],
            'cancelled' => [],
        ];
        
        // if(!in_array($newStatus, $allowedTranstions[$currentStatus])){

        //     return response()->json([
        //         'message' => "Invalid status transition from '$currentStatus' to '$newStatus'.",
        //     ], 422);
        // };

        // $order->update([
        //     'status' => $validated['status'],
        // ]);

        $result = DB::transaction(function () use ($order, $newStatus, $allowedTransitions) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentStatus = $lockedOrder->status;
            $allowed = $allowedTransitions[$currentStatus] ?? [];

            // if (! in_array($newStatus, $allowed, true)) {
            //     return ['updated' => false, 'current_status' => $currentStatus];
            // }
            if (! in_array($newStatus, $allowed, true)) {
                return [
                    'updated' => false,
                    'message' => "Invalid status transition from '$currentStatus' to '$newStatus'.",
                ];
            }

            if ($newStatus === 'processing' && $lockedOrder->payment_status !== 'paid') {
                return [
                    'updated' => false,
                    'message' => 'Payment must be verified before processing this order.',
                ];
            }
            if (
                $newStatus === 'cancelled' &&
                in_array($lockedOrder->payment_status, ['submitted', 'paid'], true)
            ) {
                return [
                    'updated' => false,
                    'message' => 'Resolve the submitted payment or refund before canceling this order.',
                ];
            }
            $lockedOrder->update(['status' => $newStatus]);

            return ['updated' => true, 'order' => $lockedOrder];
        });

        if (! $result['updated']) {
            return response()->json([
                'message' => $result['message'],
            ], 422);
        }

        // if (! $result['updated']) {
        //     return response()->json([
        //         'message' => "Invalid status transition from '{$result['current_status']}' to '$newStatus'.",
        //     ], 422);
        // }

        $order = $result['order'];

        // $order->load(['user', 'orderItems.product']);
        return response()->json([
            'message' => 'Order status updated successfully.',
            'order' => new OrderResource($order),
        ], 200);
    }
    public function reviewPayment(Request $request, Order $order)
    {
        $validated = $request->validate([
            'payment_status' => ['required', 'in:paid,rejected'],
        ]);

        $result = DB::transaction(function () use ($order, $validated, $request) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedOrder->status !== 'pending' ||
                $lockedOrder->payment_status !== 'submitted' ||
                ! $lockedOrder->payment_reference
            ) {
                return null;
            }

            $lockedOrder->update([
                'payment_status' => $validated['payment_status'],
                'payment_verified_at' => now(),
                'payment_verified_by' => $request->user()->id,
            ]);

            return $lockedOrder;
        });

        if (! $result) {
            return response()->json([
                'message' => 'This order has no submitted payment to review.',
            ], 422);
        }

        return new OrderResource($result);
    }
}
