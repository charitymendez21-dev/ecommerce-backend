<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reviews\ReviewRequest;
use App\Http\Resources\Catalog\ProductReviewResource;
use App\Models\Product;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ReviewController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly ReviewService $reviews) {}

    public function eligibility(Request $request, int $product): JsonResponse
    {
        $record = Product::withTrashed()->findOrFail($product);
        $data = $this->reviews->eligibility($request->user(), $record);

        return response()->json([
            'data' => [
                'can_review' => $data['can_review'],
                'has_reviewed' => $data['has_reviewed'],
                'my_review' => $data['my_review'] ? new ProductReviewResource($data['my_review']) : null,
            ],
        ]);
    }

    public function store(ReviewRequest $request, int $product): ProductReviewResource
    {
        $record = Product::withTrashed()->findOrFail($product);

        return new ProductReviewResource(
            $this->reviews->createOrUpdate($request->user(), $record, $request->validated()),
        );
    }

    public function update(ReviewRequest $request, int $review): ProductReviewResource
    {
        $record = Review::query()->findOrFail($review);
        $this->authorize('update', $record);

        return new ProductReviewResource($this->reviews->update($record, $request->validated()));
    }

    public function destroy(Request $request, int $review): JsonResponse
    {
        $record = Review::query()->findOrFail($review);
        $this->authorize('delete', $record);
        $this->reviews->delete($record);

        return response()->json(['message' => 'Review deleted.']);
    }
}
