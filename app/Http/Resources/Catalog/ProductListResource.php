<?php

namespace App\Http\Resources\Catalog;

use App\Support\PublicImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $image = $this->images->firstWhere('is_primary', true) ?? $this->images->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'brand' => $this->whenLoaded('brand', fn () => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ] : null),
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'image_url' => PublicImageUrl::fromPath($image?->image_path),
            'price' => $this->price,
            'sale_price' => $this->sale_price,
            'rating' => $this->reviews_avg_rating !== null ? (float) $this->reviews_avg_rating : null,
            'reviews_count' => (int) ($this->reviews_count ?? 0),
            'in_stock' => $this->stock_quantity > 0,
        ];
    }
}
