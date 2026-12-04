<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(private readonly OrderTotalsCalculator $totals) {}

    public function getForUser(User $user): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);
        $cart->load(['items.product.category', 'items.product.images']);

        $cart->setAttribute('subtotal', $this->totals->calculate(
            $cart->items->map(fn (CartItem $item): array => [
                'unit_price' => $this->unitPrice($item->product),
                'quantity' => $item->quantity,
            ]),
        )['subtotal']);
        $cart->setAttribute('item_count', (int) $cart->items->sum('quantity'));

        return $cart;
    }

    public function addItem(User $user, int $productId, int $quantity): Cart
    {
        DB::transaction(function () use ($user, $productId, $quantity): void {
            $cart = $this->lockCart($user);
            $product = $this->lockProduct($productId);
            $this->assertAvailable($product, 'product_id');

            $item = $cart->items()->where('product_id', $productId)->lockForUpdate()->first();
            $newQuantity = ($item?->quantity ?? 0) + $quantity;
            $this->assertStock($product, $newQuantity);

            if ($item) {
                $item->update(['quantity' => $newQuantity]);
            } else {
                $cart->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $newQuantity,
                ]);
            }
        });

        return $this->getForUser($user);
    }

    public function updateItem(User $user, int $itemId, int $quantity): Cart
    {
        DB::transaction(function () use ($user, $itemId, $quantity): void {
            $cart = $this->lockCart($user);
            $itemReference = $cart->items()->findOrFail($itemId);
            $product = $this->lockProduct($itemReference->product_id);
            $this->assertAvailable($product, 'quantity');
            $this->assertStock($product, $quantity);

            $item = $cart->items()->lockForUpdate()->findOrFail($itemId);
            $item->update(['quantity' => $quantity]);
        });

        return $this->getForUser($user);
    }

    public function removeItem(User $user, int $itemId): Cart
    {
        DB::transaction(function () use ($user, $itemId): void {
            $cart = $this->lockCart($user);
            $cart->items()->lockForUpdate()->findOrFail($itemId)->delete();
        });

        return $this->getForUser($user);
    }

    public function clear(User $user): Cart
    {
        DB::transaction(function () use ($user): void {
            $cart = $this->lockCart($user);
            $cart->items()->delete();
        });

        return $this->getForUser($user);
    }

    public function unitPrice(?Product $product): string
    {
        return (string) ($product?->sale_price ?? $product?->price ?? '0.00');
    }

    private function lockCart(User $user): Cart
    {
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        return Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
    }

    private function lockProduct(int $productId): ?Product
    {
        return Product::withTrashed()->lockForUpdate()->find($productId);
    }

    private function assertAvailable(?Product $product, string $field): void
    {
        $category = $product
            ? Category::withTrashed()->lockForUpdate()->find($product->category_id)
            : null;

        if (
            $product === null
            || $product->trashed()
            || $product->status !== 'active'
            || $category === null
            || $category->trashed()
            || $category->status !== 'active'
        ) {
            $name = $product?->name ?? 'This product';
            throw ValidationException::withMessages([
                $field => ["{$name} is no longer available for purchase."],
            ]);
        }
    }

    private function assertStock(Product $product, int $quantity): void
    {
        if ($quantity > $product->stock_quantity) {
            throw ValidationException::withMessages([
                'quantity' => [
                    "Only {$product->stock_quantity} unit(s) of {$product->name} are currently available.",
                ],
            ]);
        }
    }
}
