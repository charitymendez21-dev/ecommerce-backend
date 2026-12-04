<?php

namespace App\Http\Resources\Catalog;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $nameParts = preg_split('/\s+/', trim((string) $this->user?->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $firstName = $nameParts[0] ?? 'Customer';
        $lastInitial = count($nameParts) > 1 ? mb_substr($nameParts[count($nameParts) - 1], 0, 1).'.' : '';

        return [
            'id' => $this->id,
            'user' => [
                'first_name' => $firstName,
                'last_initial' => $lastInitial,
                'display_name' => trim($firstName.' '.$lastInitial),
            ],
            'rating' => (int) $this->rating,
            'comment' => $this->comment,
            'date' => $this->created_at,
        ];
    }
}
