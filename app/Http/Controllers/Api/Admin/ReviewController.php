<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReviewIndexRequest;
use App\Http\Resources\Admin\AdminReviewResource;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function index(AdminReviewIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Review::query()
            ->with(['user:id,name', 'product:id,name,slug'])
            ->when($filters['product'] ?? null, fn ($query, int $product) => $query->where('product_id', $product))
            ->when($filters['rating'] ?? null, fn ($query, int $rating) => $query->where('rating', $rating))
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('comment', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();

        return AdminReviewResource::collection($query);
    }

    public function destroy(int $review): JsonResponse
    {
        $record = Review::query()->findOrFail($review);
        $this->reviews->delete($record);

        return response()->json(['message' => 'Review deleted.']);
    }
}
