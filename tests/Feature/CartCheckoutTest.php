<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_cart_or_checkout_endpoints(): void
    {
        $this->getJson('/api/cart')->assertUnauthorized();
        $this->getJson('/api/checkout/summary')->assertUnauthorized();
        $this->postJson('/api/checkout', [])->assertUnauthorized();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->getJson('/api/cart')
            ->assertForbidden();
    }

    public function test_customer_can_add_update_remove_and_clear_cart_items(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']));
        $product = $this->createProduct(['stock_quantity' => 5, 'price' => 20]);

        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('data.item_count', 2)
            ->assertJsonPath('data.subtotal', '40.00');
        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('data.item_count', 4);

        $itemId = Cart::query()->firstOrFail()->items()->firstOrFail()->id;
        $this->patchJson("/api/cart/items/{$itemId}", ['quantity' => 3])
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity', 3);
        $this->patchJson("/api/cart/items/{$itemId}", ['quantity' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity')
            ->assertJsonPath('errors.quantity.0', 'Only 5 unit(s) of '.$product->name.' are currently available.');

        $this->deleteJson("/api/cart/items/{$itemId}")
            ->assertOk()
            ->assertJsonPath('data.item_count', 0);

        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 1])->assertOk();
        $this->deleteJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('data.items', []);
    }

    public function test_cart_rejects_unavailable_products_and_customer_cannot_touch_another_cart_item(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $otherCustomer = User::factory()->create(['role' => 'customer']);
        $product = $this->createProduct();

        $this->actingAs($owner)->postJson('/api/cart/items', [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();
        $itemId = Cart::query()->where('user_id', $owner->id)->firstOrFail()->items()->firstOrFail()->id;

        $this->actingAs($otherCustomer)
            ->patchJson("/api/cart/items/{$itemId}", ['quantity' => 2])
            ->assertNotFound();

        $inactive = $this->createProduct(['status' => 'inactive', 'slug' => 'inactive-product']);
        $this->postJson('/api/cart/items', ['product_id' => $inactive->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $inactiveCategoryProduct = $this->createProduct([
            'slug' => 'inactive-category-product',
            'category_id' => Category::create([
                'name' => 'Inactive Cart Category',
                'slug' => 'inactive-cart-category',
                'status' => 'inactive',
            ])->id,
        ]);
        $this->postJson('/api/cart/items', ['product_id' => $inactiveCategoryProduct->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('product_id');

        $this->assertSame(1, Cart::query()->where('user_id', $owner->id)->firstOrFail()->items()->count());
    }

    public function test_cart_flags_reduced_stock_and_allows_quantity_to_be_lowered(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']));
        $product = $this->createProduct(['stock_quantity' => 3]);
        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 3])->assertOk();
        $product->update(['stock_quantity' => 1]);
        $itemId = Cart::query()->firstOrFail()->items()->firstOrFail()->id;

        $this->getJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('data.items.0.is_available', false)
            ->assertJsonPath('data.items.0.stock_available', 1);
        $this->patchJson("/api/cart/items/{$itemId}", ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('data.items.0.is_available', true);
    }

    public function test_checkout_creates_order_snapshots_totals_stock_logs_and_clears_cart(): void
    {
        config()->set('shop.shipping_fee', 5);
        config()->set('shop.tax_rate', 0.10);
        config()->set('shop.free_shipping_threshold', null);
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer);
        $product = $this->createProduct([
            'price' => 20,
            'sale_price' => 15,
            'stock_quantity' => 5,
        ]);
        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 2])->assertOk();

        $summary = $this->getJson('/api/checkout/summary')
            ->assertOk()
            ->assertJsonPath('data.currency', 'PHP')
            ->assertJsonPath('data.subtotal', '30.00')
            ->assertJsonPath('data.shipping_fee', '5.00')
            ->assertJsonPath('data.tax', '3.00')
            ->assertJsonPath('data.grand_total', '38.00')
            ->json('data');

        $response = $this->postJson('/api/checkout', $this->checkoutPayload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.payment_method', 'cod')
            ->assertJsonPath('data.subtotal', '30.00')
            ->assertJsonPath('data.grand_total', $summary['grand_total'])
            ->assertJsonPath('data.items.0.product_name', $product->name)
            ->assertJsonPath('data.items.0.sku', $product->sku)
            ->assertJsonPath('data.items.0.unit_price', '15.00')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.line_total', '30.00');

        $orderId = $response->json('data.id');
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $orderId,
            'from_status' => null,
            'to_status' => 'pending',
            'changed_by' => $customer->id,
        ]);
        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertSame(0, Cart::query()->where('user_id', $customer->id)->firstOrFail()->items()->count());
        $this->assertDatabaseHas('inventory_logs', [
            'product_id' => $product->id,
            'user_id' => $customer->id,
            'change' => -2,
            'quantity_before' => 5,
            'quantity_after' => 3,
            'reason' => 'order',
        ]);

        $product->update(['price' => 99, 'sale_price' => null]);
        $this->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_price', '15.00')
            ->assertJsonPath('data.items.0.line_total', '30.00');
    }

    public function test_checkout_with_insufficient_stock_rolls_back_order_inventory_and_cart_changes(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer);
        $product = $this->createProduct(['stock_quantity' => 3]);
        $this->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 3])->assertOk();
        $product->update(['stock_quantity' => 1]);

        $this->postJson('/api/checkout', $this->checkoutPayload())
            ->assertUnprocessable()
            ->assertJsonPath('problems.0.product_id', $product->id)
            ->assertJsonPath('problems.0.requested', 3)
            ->assertJsonPath('problems.0.available', 1);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, OrderItem::query()->count());
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame(0, InventoryLog::query()->count());
        $this->assertSame(3, Cart::query()->where('user_id', $customer->id)->firstOrFail()->items()->firstOrFail()->quantity);
    }

    public function test_order_confirmation_is_scoped_to_the_authenticated_customer(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $order = Order::create([
            'order_number' => 'ORD-OWNED-1',
            'user_id' => $owner->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'customer']))
            ->getJson("/api/orders/{$order->id}")
            ->assertNotFound();
    }

    /**
     * Locking the cart and then product rows in ascending product ID order serializes
     * competing checkouts on MySQL/PostgreSQL; the later checkout rechecks stock under
     * lock. SQLite feature tests do not provide equivalent row-level FOR UPDATE locks.
     */
    public function test_second_checkout_cannot_buy_the_last_unit_after_stock_is_consumed(): void
    {
        $firstCustomer = User::factory()->create(['role' => 'customer']);
        $secondCustomer = User::factory()->create(['role' => 'customer']);
        $product = $this->createProduct(['stock_quantity' => 1]);

        $this->actingAs($firstCustomer)
            ->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();
        $this->actingAs($secondCustomer)
            ->postJson('/api/cart/items', ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $this->actingAs($firstCustomer)->postJson('/api/checkout', $this->checkoutPayload())->assertCreated();
        $this->actingAs($secondCustomer)
            ->postJson('/api/checkout', $this->checkoutPayload())
            ->assertUnprocessable()
            ->assertJsonPath('problems.0.available', 0);

        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertSame(1, Order::query()->count());
    }

    private function checkoutPayload(): array
    {
        return [
            'shipping_name' => 'Taylor Customer',
            'shipping_address' => '123 Example Street, Test City',
            'contact_number' => '+1 555 123 4567',
            'payment_method' => 'cod',
            'notes' => 'Leave at front desk',
        ];
    }

    private function createProduct(array $overrides = []): Product
    {
        static $index = 0;
        $index++;
        $category = Category::create([
            'name' => 'Cart Category '.$index,
            'slug' => 'cart-category-'.$index,
            'status' => 'active',
        ]);

        return Product::create(array_merge([
            'name' => 'Cart Product '.$index,
            'slug' => 'cart-product-'.$index,
            'sku' => 'CART-SKU-'.$index,
            'category_id' => $category->id,
            'brand_id' => null,
            'description' => 'Cart test product.',
            'price' => 25,
            'sale_price' => null,
            'stock_quantity' => 10,
            'low_stock_threshold' => 2,
            'is_featured' => false,
            'status' => 'active',
        ], $overrides));
    }
}
