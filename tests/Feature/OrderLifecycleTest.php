<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_order_history_is_private_and_other_orders_return_not_found(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);
        $order = $this->createOrder($customer);
        $otherOrder = $this->createOrder($otherCustomer);

        $this->actingAs($customer)
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', $order->order_number)
            ->assertJsonPath('data.0.item_count', 1)
            ->assertJsonPath('data.0.status', 'pending');
        $this->getJson("/api/orders/{$otherOrder->id}")->assertNotFound();
        $this->postJson("/api/orders/{$otherOrder->id}/cancel", ['reason' => 'Not mine'])->assertNotFound();
    }

    public function test_customer_can_cancel_pending_order_once_and_stock_is_restored_with_history(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $product = $this->createProduct(['stock_quantity' => 4]);
        $order = $this->createOrder($customer, $product, 'pending', 2);

        $this->actingAs($customer)
            ->postJson("/api/orders/{$order->id}/cancel", ['reason' => 'Ordered by mistake'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.can_cancel', false)
            ->assertJsonPath('data.status_history.1.note', 'Ordered by mistake');

        $this->assertSame(6, $product->fresh()->stock_quantity);
        $this->assertNotNull($order->fresh()->cancelled_at);
        $this->assertDatabaseHas('inventory_logs', [
            'product_id' => $product->id,
            'user_id' => $customer->id,
            'change' => 2,
            'quantity_before' => 4,
            'quantity_after' => 6,
            'reason' => 'cancel',
        ]);
        $this->assertSame(2, OrderStatusHistory::query()->where('order_id', $order->id)->count());

        $this->postJson("/api/orders/{$order->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->assertSame(6, $product->fresh()->stock_quantity);
        $this->assertSame(1, InventoryLog::query()->where('reason', 'cancel')->count());
        $this->assertSame(2, OrderStatusHistory::query()->where('order_id', $order->id)->count());
    }

    public function test_customer_cannot_cancel_processing_shipped_or_delivered_orders(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer);

        foreach (['processing', 'shipped', 'delivered'] as $status) {
            $product = $this->createProduct(['stock_quantity' => 4]);
            $order = $this->createOrder($customer, $product, $status, 2);

            $this->postJson("/api/orders/{$order->id}/cancel")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');
            $this->assertSame($status, $order->fresh()->status);
            $this->assertSame(4, $product->fresh()->stock_quantity);
        }

        $this->assertSame(0, InventoryLog::query()->where('reason', 'cancel')->count());
    }

    public function test_admin_can_advance_order_through_processing_shipped_and_delivered(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->createOrder($customer);
        $this->actingAs($admin);

        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'processing', 'note' => 'Packing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.allowed_next_statuses.0', 'shipped');
        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertOk()
            ->assertJsonPath('data.status', 'shipped');
        $this->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'delivered'])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.payment_status', 'paid');

        $order->refresh();
        $this->assertNotNull($order->shipped_at);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame(4, OrderStatusHistory::query()->where('order_id', $order->id)->count());
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'from_status' => 'pending',
            'to_status' => 'processing',
            'changed_by' => $admin->id,
            'note' => 'Packing',
        ]);
    }

    public function test_invalid_admin_status_transitions_are_rejected(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $pending = $this->createOrder($customer);
        $delivered = $this->createOrder($customer, null, 'delivered');
        $cancelled = $this->createOrder($customer, null, 'cancelled');

        $this->patchJson("/api/admin/orders/{$pending->id}/status", ['status' => 'delivered'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', 'Order cannot transition from pending to delivered.');
        $this->patchJson("/api/admin/orders/{$delivered->id}/status", ['status' => 'pending'])->assertUnprocessable();
        $this->patchJson("/api/admin/orders/{$cancelled->id}/status", ['status' => 'processing'])->assertUnprocessable();
        $this->assertSame(0, InventoryLog::query()->where('reason', 'cancel')->count());
    }

    public function test_admin_can_cancel_processing_order_and_restore_soft_deleted_product_stock(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->createProduct(['stock_quantity' => 4]);
        $order = $this->createOrder($customer, $product, 'processing', 2);
        $product->delete();

        $this->actingAs($admin)
            ->patchJson("/api/admin/orders/{$order->id}/status", ['status' => 'cancelled', 'note' => 'Customer contacted support'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(6, Product::withTrashed()->findOrFail($product->id)->stock_quantity);
        $this->assertNotNull($order->fresh()->cancelled_at);
        $this->assertDatabaseHas('inventory_logs', [
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'change' => 2,
            'reason' => 'cancel',
        ]);
    }

    public function test_admin_order_filters_search_status_counts_and_customer_forbidden(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'name' => 'River Example',
            'email' => 'river@example.test',
        ]);
        $matching = $this->createOrder($customer, null, 'pending', 1, 'CONTACT-SEARCH-1');
        $matching->forceFill(['created_at' => '2026-01-15 12:00:00'])->save();
        $this->createOrder(User::factory()->create(['role' => 'customer']), null, 'delivered');

        $this->actingAs(User::factory()->create(['role' => 'customer']))
            ->getJson('/api/admin/orders')
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->getJson('/api/admin/orders?search=river%40example.test&status=pending&payment_status=unpaid&date_from=2026-01-15&date_to=2026-01-15')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matching->id)
            ->assertJsonPath('data.0.customer.name', 'River Example')
            ->assertJsonPath('data.0.customer.email', 'river@example.test');

        $this->getJson('/api/admin/orders/status-counts')
            ->assertOk()
            ->assertJsonPath('data.pending', 1)
            ->assertJsonPath('data.delivered', 1);
        $this->getJson('/api/admin/orders?search=CONTACT-SEARCH-1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', $matching->order_number);
    }

    private function createOrder(
        User $customer,
        ?Product $product = null,
        string $status = 'pending',
        int $quantity = 1,
        ?string $contactNumber = null,
    ): Order {
        $product ??= $this->createProduct(['stock_quantity' => 4]);
        $unitPrice = (float) ($product->sale_price ?? $product->price);
        $order = Order::create([
            'order_number' => 'ORD-TEST-'.strtoupper(uniqid()),
            'user_id' => $customer->id,
            'status' => $status,
            'payment_status' => $status === 'delivered' ? 'paid' : 'unpaid',
            'payment_method' => 'cod',
            'shipping_name' => $customer->name,
            'shipping_address' => '12 Test Road',
            'contact_number' => $contactNumber ?? '+1 555 010 2222',
            'subtotal' => $unitPrice * $quantity,
            'shipping_fee' => 5,
            'tax' => 1,
            'grand_total' => ($unitPrice * $quantity) + 6,
            'total' => ($unitPrice * $quantity) + 6,
            'shipped_at' => in_array($status, ['shipped', 'delivered'], true) ? now() : null,
            'delivered_at' => $status === 'delivered' ? now() : null,
            'cancelled_at' => $status === 'cancelled' ? now() : null,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'line_total' => $unitPrice * $quantity,
        ]);

        $paths = [
            'pending' => ['pending'],
            'processing' => ['pending', 'processing'],
            'shipped' => ['pending', 'processing', 'shipped'],
            'delivered' => ['pending', 'processing', 'shipped', 'delivered'],
            'cancelled' => ['pending', 'cancelled'],
        ];
        $fromStatus = null;
        foreach ($paths[$status] as $toStatus) {
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'changed_by' => $customer->id,
                'created_at' => now(),
            ]);
            $fromStatus = $toStatus;
        }

        return $order;
    }

    private function createProduct(array $overrides = []): Product
    {
        static $index = 0;
        $index++;
        $category = Category::create([
            'name' => "Order Category {$index}",
            'slug' => "order-category-{$index}",
            'status' => 'active',
        ]);

        return Product::create(array_merge([
            'name' => "Order Product {$index}",
            'slug' => "order-product-{$index}",
            'sku' => "ORDER-SKU-{$index}",
            'category_id' => $category->id,
            'price' => 20,
            'sale_price' => null,
            'stock_quantity' => 4,
            'low_stock_threshold' => 1,
            'is_featured' => false,
            'status' => 'active',
        ], $overrides));
    }
}
