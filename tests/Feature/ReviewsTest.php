<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_delivered_orders_qualify_and_repeated_submission_updates_the_review(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $product = $this->createProduct();
        $pending = $this->createOrder($customer, $product, 'pending');

        $this->actingAs($customer)
            ->getJson("/api/products/{$product->id}/review-eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', false)
            ->assertJsonPath('data.has_reviewed', false);
        $this->postJson("/api/products/{$product->id}/reviews", ['rating' => 5])
            ->assertForbidden();

        $pending->update(['status' => 'shipped']);
        $this->postJson("/api/products/{$product->id}/reviews", ['rating' => 4])
            ->assertForbidden();

        $pending->update(['status' => 'delivered']);
        $this->getJson("/api/products/{$product->id}/review-eligibility")
            ->assertOk()
            ->assertJsonPath('data.can_review', true);

        $this->postJson("/api/products/{$product->id}/reviews", [
            'rating' => 5,
            'comment' => 'First version',
        ])->assertCreated()->assertJsonPath('data.rating', 5);
        $this->postJson("/api/products/{$product->id}/reviews", [
            'rating' => 3,
            'comment' => 'Updated version',
        ])->assertOk()->assertJsonPath('data.comment', 'Updated version');

        $this->assertSame(1, Review::query()->where('product_id', $product->id)->count());
        $this->assertSame(3, (int) $product->fresh()->avg_rating);
        $this->assertSame(1, $product->fresh()->reviews_count);
    }

    public function test_review_update_and_delete_recalculate_aggregates_and_enforce_ownership(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $other = User::factory()->create(['role' => 'customer']);
        $product = $this->createProduct();
        $this->createOrder($owner, $product, 'delivered');
        $this->createOrder($other, $product, 'delivered');

        $this->actingAs($owner)->postJson("/api/products/{$product->id}/reviews", ['rating' => 5])
            ->assertCreated();
        $ownerReview = Review::query()->where('user_id', $owner->id)->firstOrFail();
        $this->actingAs($other)->postJson("/api/products/{$product->id}/reviews", ['rating' => 3])
            ->assertCreated();
        $otherReview = Review::query()->where('user_id', $other->id)->firstOrFail();

        $this->assertSame(4, (int) $product->fresh()->avg_rating);
        $this->actingAs($other)
            ->putJson("/api/reviews/{$ownerReview->id}", ['rating' => 1])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patchJson("/api/reviews/{$ownerReview->id}", ['rating' => 1, 'comment' => 'Edited'])
            ->assertOk();
        $this->assertSame(2, (int) $product->fresh()->avg_rating);

        $this->actingAs($owner)->deleteJson("/api/reviews/{$ownerReview->id}")->assertOk();
        $this->assertSame(3, (int) $product->fresh()->avg_rating);
        $this->actingAs($other)->deleteJson("/api/reviews/{$otherReview->id}")->assertOk();
        $this->assertSame(0, (int) $product->fresh()->avg_rating);
        $this->assertSame(0, $product->fresh()->reviews_count);
    }

    public function test_admin_review_deletion_recalculates_rating_and_customer_resource_hides_email(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Private Customer']);
        $product = $this->createProduct();
        $this->createOrder($customer, $product, 'delivered');
        $this->actingAs($customer)->postJson("/api/products/{$product->id}/reviews", [
            'rating' => 4,
            'comment' => 'Useful',
        ])->assertCreated()->assertJsonMissingPath('data.user.email');

        $review = Review::query()->firstOrFail();
        $this->getJson('/api/admin/reviews')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->getJson("/api/admin/reviews?product={$product->id}&rating=4&search=Useful")
            ->assertOk()
            ->assertJsonPath('data.0.user.display_name', 'Private C.')
            ->assertJsonMissingPath('data.0.user.email')
            ->assertJsonPath('data.0.product.name', $product->name);

        $this->deleteJson("/api/admin/reviews/{$review->id}")->assertOk();
        $this->assertSame(0, (int) $product->fresh()->avg_rating);
        $this->assertSame(0, $product->fresh()->reviews_count);
    }

    public function test_rating_outside_one_to_five_is_rejected(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $product = $this->createProduct();
        $this->createOrder($customer, $product, 'delivered');

        $this->actingAs($customer)
            ->postJson("/api/products/{$product->id}/reviews", ['rating' => 6])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rating');
    }

    private function createOrder(User $customer, Product $product, string $status): Order
    {
        $order = Order::create([
            'order_number' => 'REVIEW-'.strtoupper(uniqid()),
            'user_id' => $customer->id,
            'status' => $status,
            'payment_status' => 'paid',
            'payment_method' => 'cod',
            'shipping_name' => $customer->name,
            'shipping_address' => 'Review testing address',
            'contact_number' => '+1 555 010 2000',
            'subtotal' => 20,
            'shipping_fee' => 0,
            'tax' => 0,
            'grand_total' => 20,
            'total' => 20,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit_price' => 20,
            'quantity' => 1,
            'line_total' => 20,
        ]);

        return $order;
    }

    private function createProduct(): Product
    {
        $index = Product::withTrashed()->count() + 1;
        $category = Category::create([
            'name' => "Review Category {$index}",
            'slug' => "review-category-{$index}",
            'status' => 'active',
        ]);

        return Product::create([
            'name' => "Review Product {$index}",
            'slug' => "review-product-{$index}",
            'sku' => "REVIEW-SKU-{$index}",
            'category_id' => $category->id,
            'price' => 20,
            'sale_price' => null,
            'stock_quantity' => 5,
            'low_stock_threshold' => 1,
            'is_featured' => false,
            'status' => 'active',
        ]);
    }
}
