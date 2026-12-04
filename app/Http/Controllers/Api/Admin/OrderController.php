<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminOrderIndexRequest;
use App\Http\Requests\Admin\AdminOrderStatusRequest;
use App\Http\Resources\Admin\AdminOrderResource;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function __construct(private readonly OrderStatusService $statusService) {}

    public function index(AdminOrderIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $orders = Order::query()
            ->with(['user:id,name,email', 'previewItem.product.images'])
            ->withSum('items', 'quantity')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn ($query, string $status) => $query->where('payment_status', $status))
            ->when($filters['date_from'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhere('contact_number', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when(($filters['sort'] ?? 'newest') === 'oldest', fn ($query) => $query->orderBy('created_at'))
            ->when(($filters['sort'] ?? 'newest') === 'total_desc', fn ($query) => $query->orderByDesc('grand_total')->orderByDesc('created_at'))
            ->when(($filters['sort'] ?? 'newest') === 'total_asc', fn ($query) => $query->orderBy('grand_total')->orderByDesc('created_at'))
            ->when(($filters['sort'] ?? 'newest') === 'newest', fn ($query) => $query->latest())
            ->paginate($filters['per_page'] ?? 10);

        return AdminOrderResource::collection($orders);
    }

    public function show(int $order): AdminOrderResource
    {
        $record = Order::query()
            ->with(['user:id,name,email', 'items.product.images', 'statusHistories.changedBy:id,name'])
            ->findOrFail($order);

        return new AdminOrderResource($record);
    }

    public function updateStatus(AdminOrderStatusRequest $request, int $order): AdminOrderResource
    {
        $record = $this->statusService->transition(
            $order,
            $request->validated('status'),
            $request->user(),
            $request->validated('note'),
        );

        return new AdminOrderResource($record);
    }

    public function statusCounts(): JsonResponse
    {
        $counts = array_fill_keys(array_map(fn (OrderStatus $status): string => $status->value, OrderStatus::cases()), 0);
        $rows = Order::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->get();

        foreach ($rows as $row) {
            $counts[$row->status] = (int) $row->aggregate;
        }

        return response()->json(['data' => $counts]);
    }
}
