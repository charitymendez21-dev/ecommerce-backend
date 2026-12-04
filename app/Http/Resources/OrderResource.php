<?php

namespace App\Http\Resources;

use App\Services\OrderStatusService;
use App\Support\PublicImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'shipping_name' => $this->shipping_name,
            'shipping_address' => $this->shipping_address,
            'contact_number' => $this->contact_number,
            'notes' => $this->notes,
            'shipped_at' => $this->shipped_at,
            'delivered_at' => $this->delivered_at,
            'cancelled_at' => $this->cancelled_at,
            'subtotal' => $this->subtotal,
            'shipping_fee' => $this->shipping_fee,
            'tax' => $this->tax,
            'grand_total' => $this->grand_total,
            'total' => $this->grand_total ?? $this->total,
            'item_count' => $this->items_sum_quantity ?? ($this->relationLoaded('items') ? $this->items->sum('quantity') : null),
            'preview_image' => $this->previewImage(),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'status_history' => OrderStatusHistoryResource::collection($this->whenLoaded('statusHistories')),
            'can_cancel' => $request->user()?->role === 'customer'
                && $request->user()?->id === $this->user_id
                && app(OrderStatusService::class)->canCustomerCancel($this->status),
            'created_at' => $this->created_at,
        ];
    }

    private function previewImage(): ?string
    {
        $product = $this->relationLoaded('previewItem')
            ? $this->previewItem?->product
            : ($this->relationLoaded('items') ? $this->items->first()?->product : null);
        $image = $product?->images?->firstWhere('is_primary', true) ?? $product?->images?->first();

        return PublicImageUrl::fromPath($image?->image_path);
    }
}
