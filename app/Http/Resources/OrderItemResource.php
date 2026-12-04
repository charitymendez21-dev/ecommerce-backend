<?php

namespace App\Http\Resources;

use App\Support\PublicImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->product;
        $image = $product?->images?->firstWhere('is_primary', true) ?? $product?->images?->first();

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_name' => $this->product_name ?? $product?->name,
            'sku' => $this->sku ?? $product?->sku,
            'product_slug' => $product?->slug,
            'image' => PublicImageUrl::fromPath($image?->image_path),
            'unit_price' => $this->unit_price,
            'quantity' => $this->quantity,
            'line_total' => $this->line_total ?? number_format((float) $this->unit_price * $this->quantity, 2, '.', ''),
        ];
    }
}
