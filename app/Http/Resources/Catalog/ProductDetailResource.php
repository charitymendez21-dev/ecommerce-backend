<?php

namespace App\Http\Resources\Catalog;

use App\Http\Resources\Admin\ProductImageResource;
use App\Support\PublicImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $image = $this->images->firstWhere('is_primary', true) ?? $this->images->first();
        $breakdown = $this->reviews->countBy('rating');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sku' => $this->sku,
            'description' => $this->description,
            'price' => $this->price,
            'sale_price' => $this->sale_price,
            'stock_quantity' => $this->stock_quantity,
            'low_stock_threshold' => $this->low_stock_threshold,
            'is_featured' => $this->is_featured,
            'in_stock' => $this->stock_quantity > 0,
            'image_url' => PublicImageUrl::fromPath($image?->image_path),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ] : null),
            'rating' => $this->reviews_avg_rating !== null ? (float) $this->reviews_avg_rating : null,
            'reviews_count' => (int) ($this->reviews_count ?? 0),
            'rating_breakdown' => (object) [
                '1' => (int) ($breakdown->get('1', $breakdown->get(1, 0))),
                '2' => (int) ($breakdown->get('2', $breakdown->get(2, 0))),
                '3' => (int) ($breakdown->get('3', $breakdown->get(3, 0))),
                '4' => (int) ($breakdown->get('4', $breakdown->get(4, 0))),
                '5' => (int) ($breakdown->get('5', $breakdown->get(5, 0))),
            ],
        ];
    }
}
