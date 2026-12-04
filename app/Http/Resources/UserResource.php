<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $nameParts = preg_split('/\s+/', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $firstName = array_shift($nameParts) ?? '';

        return [
            'id' => $this->id,
            'name' => $this->name,
            'first_name' => $firstName,
            'last_name' => implode(' ', $nameParts),
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_path
                ? url(Storage::disk('public')->url($this->avatar_path))
                : null,
            'role' => $this->role,
        ];
    }
}
