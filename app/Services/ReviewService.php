<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Auth\Access\AuthorizationException;

class ReviewService
{
    /**
     * @return array{can_review: bool, has_reviewed: bool, my_review: Review|null}
     */
    public function eligibility(User $user, Product $product): array
    {
        $review = Review::query()
            ->where('product_id', $product->id)
            ->where('user_id', $user->id)
            ->first();

        return [
            'can_review' => $this->hasDeliveredPurchase($user, $product),
            'has_reviewed' => $review !== null,
            'my_review' => $review?->load('user:id,name'),
        ];
    }

    /**
     * @param  array{rating: int, comment?: ?string}  $data
     */
    public function createOrUpdate(User $user, Product $product, array $data): Review
    {
        return DB::transaction(function () use ($user, $product, $data): Review {
            $lockedProduct = Product::withTrashed()->lockForUpdate()->findOrFail($product->id);
            if (! $this->hasDeliveredPurchase($user, $lockedProduct)) {
                throw new AuthorizationException('You can review this product only after an order containing it has been delivered.');
            }

            $review = Review::updateOrCreate(
                ['product_id' => $lockedProduct->id, 'user_id' => $user->id],
                ['rating' => $data['rating'], 'comment' => $data['comment'] ?? null],
            );
            $this->recalculateLockedProduct($lockedProduct);

            return $review->load('user:id,name');
        });
    }

    /**
     * @param  array{rating: int, comment?: ?string}  $data
     */
    public function update(Review $review, array $data): Review
    {
        return DB::transaction(function () use ($review, $data): Review {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($review->product_id);
            $lockedReview = Review::query()->lockForUpdate()->findOrFail($review->id);
            $lockedReview->update([
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);
            $this->recalculateLockedProduct($product);

            return $lockedReview->load('user:id,name');
        });
    }

    public function delete(Review $review): void
    {
        DB::transaction(function () use ($review): void {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($review->product_id);
            $lockedReview = Review::query()->lockForUpdate()->findOrFail($review->id);
            $lockedReview->delete();
            $this->recalculateLockedProduct($product);
        });
    }

    public function recalculateProductRating(Product|int $product): void
    {
        DB::transaction(function () use ($product): void {
            $productId = $product instanceof Product ? $product->id : $product;
            $lockedProduct = Product::withTrashed()->lockForUpdate()->findOrFail($productId);
            $this->recalculateLockedProduct($lockedProduct);
        });
    }

    private function hasDeliveredPurchase(User $user, Product $product): bool
    {
        return $product->orderItems()
            ->whereHas('order', fn ($query) => $query
                ->where('user_id', $user->id)
                ->where('status', 'delivered'))
            ->exists();
    }

    private function recalculateLockedProduct(Product $product): void
    {
        $metrics = Review::query()
            ->where('product_id', $product->id)
            ->selectRaw('COUNT(*) as reviews_count, AVG(rating) as avg_rating')
            ->first();

        $product->forceFill([
            'avg_rating' => round((float) ($metrics->avg_rating ?? 0), 2),
            'reviews_count' => (int) ($metrics->reviews_count ?? 0),
        ])->save();
    }
}
