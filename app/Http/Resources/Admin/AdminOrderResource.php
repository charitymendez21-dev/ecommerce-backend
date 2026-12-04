<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\OrderResource;
use App\Services\OrderStatusService;
use Illuminate\Http\Request;

class AdminOrderResource extends OrderResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'customer' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'allowed_next_statuses' => app(OrderStatusService::class)->allowedNextStatuses($this->status),
        ]);
    }
}
