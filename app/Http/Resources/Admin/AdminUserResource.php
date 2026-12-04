<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => (bool) $this->is_active,
            'avatar_url' => $this->avatar_path
                ? url(Storage::disk('public')->url($this->avatar_path))
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'orders_count' => (int) ($this->orders_count ?? 0),
            'total_spent' => (float) ($this->total_spent ?? 0),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'orders' => $this->when(isset($this->recent_orders), $this->recent_orders),
        ];
    }
}
