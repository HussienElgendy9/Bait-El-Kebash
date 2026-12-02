<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Feature\Api\Concerns\CreatesPublishedLegalDocuments;

class OrderTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPublishedLegalDocuments;

    private int $cancellationVersionNumber;

    private int $cancellationVersionId;

    protected function setUp(): void
    {
        parent::setUp();

        $cancellationVersion = $this->createPublishedLegalVersion(
            'cancellation-refunds',
            'Cancellation & Refund Policy',
        );
        $this->cancellationVersionNumber = $cancellationVersion->version;
        $this->cancellationVersionId = $cancellationVersion->id;
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'category_id' => Category::firstOrCreate(['name' => 'خراف'])->id,
            'name' => 'خروف بلدي',
            'unit_price' => 1000,
            'unit' => 'رأس',
        ]);
    }

    private function placeOrder(array $items, string $paymentMethod = 'instapay', array $overrides = [])
    {
        return $this->postJson('/api/orders', array_merge([
            'items' => $items,
            'payment_method' => $paymentMethod,
            'accept_cancellation_policy' => true,
            'cancellation_policy_version' => $this->cancellationVersionNumber,
        ], $overrides));
    }

    public function test_order_uses_server_prices_and_snapshots_the_address(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($customer = User::factory()->create());
        $sheep = $this->product();
        $goat = $this->product(['name' => 'ماعز', 'unit_price' => 500]);

        $response = $this->placeOrder([
            ['product_id' => $sheep->id, 'quantity' => 2, 'unit_price' => 1], // client price must be ignored
            ['product_id' => $goat->id, 'quantity' => 1],
        ])->assertCreated();

        $this->assertEquals(2500, $response->json('order.total'));
        $this->assertSame($customer->address, $response->json('order.address'));
        $this->assertSame('pending', $response->json('order.status'));
        $this->assertSame('instapay', $response->json('order.payment_method'));
        $this->assertSame('unpaid', $response->json('order.payment_status'));
        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order.id'),
            'cancellation_policy_version_id' => $this->cancellationVersionId,
        ]);
        $this->assertNotNull(Order::findOrFail($response->json('order.id'))->cancellation_policy_accepted_at);
        Notification::assertSentTo($admin, NewOrderNotification::class);

        // Later profile and price changes must not rewrite the order.
        $customer->update(['address' => 'عنوان جديد']);
        $sheep->update(['unit_price' => 9999]);
        $order = Order::with('orderItems')->first();
        $this->assertSame($response->json('order.address'), $order->address);
        $this->assertEquals(2500, $order->orderItems->sum('price_snapshot'));
    }

    public function test_order_requires_cancellation_policy_acceptance(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();

        $this->postJson('/api/orders', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payment_method' => 'instapay',
            'accept_cancellation_policy' => false,
            'cancellation_policy_version' => $this->cancellationVersionNumber,
        ])->assertJsonValidationErrors('accept_cancellation_policy');

        $this->assertSame(0, Order::count());
    }

    public function test_order_rejects_an_outdated_cancellation_policy_version(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();

        $this->placeOrder(
            [['product_id' => $product->id, 'quantity' => 1]],
            'instapay',
            ['cancellation_policy_version' => $this->cancellationVersionNumber + 1],
        )->assertStatus(409);

        $this->assertSame(0, Order::count());
    }

    public function test_order_rejects_bad_items(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();
        $sold = $this->product(['name' => 'مباع', 'is_available' => false]);

        $this->placeOrder([])->assertJsonValidationErrors('items');
        $this->placeOrder([['product_id' => $sold->id, 'quantity' => 1]])->assertJsonValidationErrors('items.0.product_id');
        $this->placeOrder([['product_id' => 999, 'quantity' => 1]])->assertJsonValidationErrors('items.0.product_id');
        $this->placeOrder([['product_id' => $product->id, 'quantity' => 0]])->assertJsonValidationErrors('items.0.quantity');
        $this->placeOrder([
            ['product_id' => $product->id, 'quantity' => 1],
            ['product_id' => $product->id, 'quantity' => 1],
        ])->assertJsonValidationErrors('items.0.product_id');

        $this->assertSame(0, Order::count());
    }

    public function test_order_requires_a_supported_payment_method(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $items = [['product_id' => $this->product()->id, 'quantity' => 1]];

        $this->postJson('/api/orders', ['items' => $items])
            ->assertJsonValidationErrors('payment_method');

        $this->placeOrder($items, 'cash_on_delivery')
            ->assertJsonValidationErrors('payment_method');

        $this->assertSame(0, Order::count());
    }

    public function test_customer_cannot_set_payment_status_or_reference_during_checkout(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $product = $this->product();

        $response = $this->placeOrder(
            [['product_id' => $product->id, 'quantity' => 1]],
            'instapay',
            [
            'payment_status' => 'paid',
            'payment_reference' => 'FORGED-REFERENCE',
            ],
        )
            ->assertCreated()
            ->assertJsonPath('order.payment_status', 'unpaid')
            ->assertJsonPath('order.payment_reference', null);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order.id'),
            'payment_status' => 'unpaid',
            'payment_reference' => null,
        ]);
    }

    public function test_order_accepts_50_items_but_not_51(): void
        {
            Notification::fake();
            Sanctum::actingAs(User::factory()->create());

            $items = collect(range(1, 51))
                ->map(fn ($i) => ['product_id' => $this->product(['name' => "منتج $i"])->id, 'quantity' => 1]);

            $this->placeOrder($items->all())
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items');
            $this->assertSame(0, Order::count());

            // exactly 50 is still allowed, and all 50 rows are bulk-inserted
            $this->placeOrder($items->take(50)->all())->assertCreated();
            $this->assertSame(50, Order::first()->orderItems()->count());
        }
    
        public function test_customer_sees_only_their_own_orders(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $othersOrderId = $this->placeOrder([['product_id' => $this->product()->id, 'quantity' => 1]])->json('order.id');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/orders/{$othersOrderId}")->assertForbidden();
        $this->postJson("/api/orders/{$othersOrderId}/cancel")->assertForbidden();
    }

    public function test_customer_can_cancel_only_pending_orders(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $orderId = $this->placeOrder([['product_id' => $this->product()->id, 'quantity' => 1]])->json('order.id');

        $this->postJson("/api/orders/{$orderId}/cancel")
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled');

        $this->postJson("/api/orders/{$orderId}/cancel")->assertStatus(422);
    }

    public function test_customer_cannot_cancel_an_order_after_payment_submission_or_payment(): void
    {
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        foreach (['submitted', 'paid'] as $paymentStatus) {
            $order = Order::create([
                'user_id' => $customer->id,
                'status' => 'pending',
                'total_price' => 1000,
                'phone_number' => '01012345678',
                'address' => 'القاهرة',
                'payment_method' => 'instapay',
                'payment_status' => $paymentStatus,
                'payment_reference' => $paymentStatus === 'submitted' ? 'TX-' . $paymentStatus : 'TX-paid',
            ]);

            $this->postJson("/api/orders/{$order->id}/cancel")
                ->assertUnprocessable();

            $this->assertSame('pending', $order->fresh()->status);
        }
    }

    public function test_customer_can_cancel_an_order_after_payment_is_rejected(): void
    {
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);
        $order = Order::create([
            'user_id' => $customer->id,
            'status' => 'pending',
            'total_price' => 1000,
            'phone_number' => '01012345678',
            'address' => 'القاهرة',
            'payment_method' => 'instapay',
            'payment_status' => 'rejected',
            'payment_reference' => 'TX-REJECTED',
        ]);

        $this->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled');

        $this->assertSame('rejected', $order->fresh()->payment_status);
    }
}
