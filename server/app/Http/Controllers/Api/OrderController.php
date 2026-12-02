<?php

namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Product;
use App\Http\Resources\OrderResource;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Models\OrderItem;
use Illuminate\Validation\Rule;
use App\Models\LegalDocument;

use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    //
    public function index(Request $request){
        $orders = $request->user()
        ->orders()
        ->with('orderItems.product')
        ->latest()
        ->paginate(12);

        //  return response()->json([
        //     'orders' => $orders,
        // ]);
        return OrderResource::collection($orders);
    }
    public function store(Request $request){
        $validated = $request->validate([
            'items' => ['required','array','min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->where('is_available', true),],
            'items.*.quantity'=>['required','integer','min:1','max:100'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'payment_method' => ['required', Rule::in(['vodafone_cash', 'instapay'])],

            'accept_cancellation_policy' => ['required', 'accepted'],
            'cancellation_policy_version' => ['required', 'integer', 'min:1'],

        ]);

        $cancellationVersion = LegalDocument::where('slug', 'cancellation-refunds')
            ->firstOrFail()
            ->versions()
            ->whereNotNull('published_at')
            ->orderByDesc('version')
            ->firstOrFail();

        if ((int) $validated['cancellation_policy_version'] !== $cancellationVersion->version) {
            return response()->json([
                'message' => 'The cancellation policy has changed. Please review and accept the latest version.',
            ], 409);
        }
        $order = DB::transaction(function () use ($validated, $request, $cancellationVersion) {
                $total ='0.00';

                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'status' => 'pending',
                    'total_price' => 0,
                    'address' => $validated['address'] ?? $request->user()->address,
                    // 'address' => $request->user()->address,
                    'phone_number' =>$request->user()->phone_number,
                    'notes' =>$validated['notes'] ?? null,
                    'payment_method' => $validated['payment_method'],
                    'payment_status' => 'unpaid',

                    'cancellation_policy_version_id' => $cancellationVersion->id,
                    'cancellation_policy_accepted_at' => now(),

                    ]);
                
                // $ids = collect($validated['items'])->pluck('product_id');

                // $products = Product::findMany($ids)->keyBy('id');
                
                $rows = [];
                $created_updated_at= now();
                // foreach ($validated['items'] as $item) {

                //     // $product = Product::findOrFail($item['product_id']);
                //     $product = $products[$item['product_id']];

                //     $quantity = $item['quantity'];
                //     $unitPrice = $product->unit_price;
                //     $priceSnapshot = $unitPrice * $quantity;
                //     $total += $priceSnapshot;

                //     $rows[] = [                              // ← just collect, no query
                //         'order_id'       => $order->id,
                //         'product_id'     => $product->id,
                //         'unit_price'     => $unitPrice,
                //         'quantity'       => $quantity,
                //         'price_snapshot' => $priceSnapshot,
                //         'created_at'     => $created_updated_at,
                //         'updated_at'     => $created_updated_at,
                //     ];
                // }
                /////
                    $ids = collect($validated['items'])->pluck('product_id');

                    $products = Product::query()
                        ->whereIn('id', $ids)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($validated['items'] as $item) {
                        $product = $products->get($item['product_id']);

                        if (! $product || ! $product->is_available) {
                            throw ValidationException::withMessages([
                                'items' => ['A selected product is no longer available.'],
                            ]);
                        }

                        $quantity = $item['quantity'];
                        $unitPrice = $product->unit_price;

                        $priceSnapshot = bcmul((string) $unitPrice, (string) $quantity, 2);
                        $total = bcadd($total, $priceSnapshot, 2);

                        $rows[] = [
                            'order_id' => $order->id,
                            'product_id' => $product->id,
                            'unit_price' => $unitPrice,
                            'quantity' => $quantity,
                            'price_snapshot' => $priceSnapshot,
                            'created_at' => $created_updated_at,
                            'updated_at' => $created_updated_at,
                        ];
                    }
                ////
                
                OrderItem::insert($rows);
                $order->update(['total_price' => $total]);
                return $order;
            });

            $order->load('user','orderItems.product');

            $admins = User::whereIn('role', ['admin', 'super_admin'])->get();

            foreach ($admins as $admin) {
                $admin->notify(new NewOrderNotification($order));
            }

            return response()->json([
                'message' => 'Order created successfully.',
                'order' => new OrderResource($order),
                // 'order' => $order,
            ], 201);
    }
    public function show(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        $order->load('orderItems.product');

        // return response()->json([
        //     'order' => $order,
        // ]);
        return new OrderResource($order);
    }
    public function submitPaymentReference(Request $request, Order $order)
        {
            $validated = $request->validate([
                'payment_reference' => ['required', 'string', 'max:100'],
            ]);

            if ($order->user_id !== $request->user()->id) {
                return response()->json(['message' => 'Unauthorized.'], 403);
            }

            $order = DB::transaction(function () use ($order, $validated) {
                $lockedOrder = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $lockedOrder->status !== 'pending' ||
                    ! in_array($lockedOrder->payment_status, ['unpaid', 'rejected'], true) ||
                    ! $lockedOrder->payment_method
                ) {
                    throw ValidationException::withMessages([
                        'payment_reference' => ['This order cannot accept a payment reference.'],
                    ]);
                }

                $lockedOrder->update([
                    'payment_reference' => $validated['payment_reference'],
                    'payment_status' => 'submitted',
                    'payment_submitted_at' => now(),
                    'payment_verified_at' => null,
                    'payment_verified_by' => null,
                ]);

                return $lockedOrder;
            });

            $order->load('orderItems.product');

            return new OrderResource($order);
        }
        
    public function cancel(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 403);
        }

        // if ($order->status !== 'pending') {
        //     return response()->json([
        //         'message' => 'Only pending orders can be canceled.',
        //     ], 422);
        // }



        // $order->update(['status' => 'cancelled']);


        $cancelled = DB::transaction(function () use ($order) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedOrder->status !== 'pending' ||
                ! in_array($lockedOrder->payment_status, ['unpaid', 'rejected'], true)
            ) {
                return false;
            }

            $lockedOrder->update(['status' => 'cancelled']);

            return true;
        });

        if (! $cancelled) {
            return response()->json([
                'message' => 'Only pending orders can be canceled.',
            ], 422);
        }

        $order->refresh();
        $order->load('orderItems.product');

        return response()->json([
            'message' => 'Order canceled successfully.',
            'order' => new OrderResource($order),
        ], 200);
    }
}
