<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $customer, array $attributes = []): Order
    {
        return Order::create($attributes + [
            'user_id' => $customer->id,
            'status' => 'pending',
            'total_price' => 1250,
            'phone_number' => '01012345678',
            'address' => 'القاهرة',
            'payment_method' => 'instapay',
            'payment_status' => 'unpaid',
        ]);
    }

    public function test_customer_can_submit_a_transfer_reference_for_their_order(): void
    {
        $customer = User::factory()->create();
        $order = $this->order($customer);
        Sanctum::actingAs($customer);

        $this->postJson("/api/orders/{$order->id}/payment-reference", [
            'payment_reference' => 'IPN-123456',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'instapay')
            ->assertJsonPath('data.payment_status', 'submitted')
            ->assertJsonPath('data.payment_reference', 'IPN-123456');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'submitted',
            'payment_reference' => 'IPN-123456',
        ]);
        $this->assertNotNull($order->fresh()->payment_submitted_at);
    }

    public function test_customer_cannot_submit_a_reference_for_another_customers_order(): void
    {
        $order = $this->order(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/orders/{$order->id}/payment-reference", [
            'payment_reference' => 'IPN-123456',
        ])->assertForbidden();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_customer_cannot_replace_a_reference_while_payment_is_under_review(): void
    {
        $customer = User::factory()->create();
        $order = $this->order($customer, [
            'payment_status' => 'submitted',
            'payment_reference' => 'IPN-OLD',
        ]);
        Sanctum::actingAs($customer);

        $this->postJson("/api/orders/{$order->id}/payment-reference", [
            'payment_reference' => 'IPN-NEW',
        ])->assertUnprocessable();

        $this->assertSame('IPN-OLD', $order->fresh()->payment_reference);
    }

    public function test_payment_reference_is_required_and_limited_to_100_characters(): void
    {
        $customer = User::factory()->create();
        $order = $this->order($customer);
        Sanctum::actingAs($customer);

        $this->postJson("/api/orders/{$order->id}/payment-reference", [
            'payment_reference' => '',
        ])->assertJsonValidationErrors('payment_reference');

        $this->postJson("/api/orders/{$order->id}/payment-reference", [
            'payment_reference' => str_repeat('A', 101),
        ])->assertJsonValidationErrors('payment_reference');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertNull($order->fresh()->payment_reference);
    }

    public function test_admin_can_verify_payment_and_then_process_the_order(): void
    {
        $admin = User::factory()->admin()->create();
        $order = $this->order(User::factory()->create(), [
            'payment_status' => 'submitted',
            'payment_reference' => 'IPN-123456',
        ]);
        Sanctum::actingAs($admin);

        $response = $this->patchJson("/api/admin/orders/{$order->id}/payment", [
            'payment_status' => 'paid',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.payment_verified_by', $admin->id);

        $this->assertNotNull($response->json('data.payment_verified_at'));

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => 'paid',
            'payment_verified_by' => $admin->id,
        ]);
        $this->assertNotNull($order->fresh()->payment_verified_at);

        $this->patchJson("/api/admin/orders/{$order->id}", ['status' => 'processing'])
            ->assertOk()
            ->assertJsonPath('order.status', 'processing');
    }

    public function test_admin_can_reject_a_payment_and_customer_can_resubmit(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $order = $this->order($customer, [
            'payment_status' => 'submitted',
            'payment_reference' => 'IPN-OLD',
        ]);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/orders/{$order->id}/payment", [
            'payment_status' => 'rejected',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'rejected');

        Sanctum::actingAs($customer);
        $this->postJson("/api/orders/{$order->id}/payment-reference", [
            'payment_reference' => 'IPN-NEW',
        ])
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'submitted')
            ->assertJsonPath('data.payment_reference', 'IPN-NEW');

        $this->assertNull($order->fresh()->payment_verified_at);
        $this->assertNull($order->fresh()->payment_verified_by);
    }

    public function test_admin_cannot_review_payment_until_customer_submits_a_reference(): void
    {
        $order = $this->order(User::factory()->create());
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->patchJson("/api/admin/orders/{$order->id}/payment", [
            'payment_status' => 'paid',
        ])->assertUnprocessable();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_admin_cannot_review_cancelled_or_already_reviewed_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $cancelledOrder = $this->order($customer, [
            'status' => 'cancelled',
            'payment_status' => 'submitted',
            'payment_reference' => 'IPN-CANCELLED',
        ]);
        $reviewedOrder = $this->order($customer, [
            'payment_status' => 'paid',
            'payment_reference' => 'IPN-PAID',
        ]);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/orders/{$cancelledOrder->id}/payment", [
            'payment_status' => 'paid',
        ])->assertUnprocessable();

        $this->patchJson("/api/admin/orders/{$reviewedOrder->id}/payment", [
            'payment_status' => 'rejected',
        ])->assertUnprocessable();

        $this->assertSame('submitted', $cancelledOrder->fresh()->payment_status);
        $this->assertSame('paid', $reviewedOrder->fresh()->payment_status);
    }

    public function test_customer_cannot_review_a_payment(): void
    {
        $order = $this->order(User::factory()->create(), [
            'payment_status' => 'submitted',
            'payment_reference' => 'IPN-123456',
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson("/api/admin/orders/{$order->id}/payment", [
            'payment_status' => 'paid',
        ])->assertForbidden();

        $this->assertSame('submitted', $order->fresh()->payment_status);
    }

    public function test_customer_order_response_hides_payment_verifier_id(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $order = $this->order($customer, [
            'payment_status' => 'paid',
            'payment_verified_by' => $admin->id,
            'payment_verified_at' => now(),
        ]);
        Sanctum::actingAs($customer);

        $response = $this->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.payment_verified_by');

        $this->assertNotNull($response->json('data.payment_verified_at'));
    }
}
