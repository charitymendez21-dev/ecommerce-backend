<?php

namespace App\Http\Resources\Cart;

use App\Support\PublicImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->product;
        $category = $product?->category;
        $available = $product !== null
            && ! $product->trashed()
            && $product->status === 'active'
            && $category !== null
            && ! $category->trashed()
            && $category->status === 'active'
            && $product->stock_quantity >= $this->quantity;
        $price = (float) ($product?->sale_price ?? $product?->price ?? 0);
        $primaryImage = $product?->images?->firstWhere('is_primary', true)
            ?? $product?->images?->first();

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'name' => $product?->name ?? 'Unavailable product',
            'slug' => $product?->slug,
            'image' => PublicImageUrl::fromPath($primaryImage?->image_path),
            'unit_price' => number_format($price, 2, '.', ''),
            'quantity' => $this->quantity,
            'line_total' => number_format(round($price * $this->quantity, 2), 2, '.', ''),
            'stock_available' => (int) ($product?->stock_quantity ?? 0),
            'low_stock_threshold' => (int) ($product?->low_stock_threshold ?? 0),
            'is_available' => $available,
        ];
    }
}
