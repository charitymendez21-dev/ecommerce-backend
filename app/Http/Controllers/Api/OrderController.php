<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CancelOrderRequest;
use App\Http\Requests\Orders\OrderIndexRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class OrderController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly OrderStatusService $statusService) {}

    public function index(OrderIndexRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['previewItem.product.images'])
            ->withSum('items', 'quantity')
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->latest()
            ->paginate($validated['per_page'] ?? 10);

        return OrderResource::collection($orders);
    }

    public function show(Request $request, int $order): OrderResource
    {
        $record = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['items.product.images', 'statusHistories.changedBy:id,name'])
            ->findOrFail($order);
        $this->authorize('view', $record);

        return new OrderResource($record);
    }

    public function cancel(CancelOrderRequest $request, int $order): OrderResource
    {
        $record = Order::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($order);
        $this->authorize('cancel', $record);

        return new OrderResource($this->statusService->transition(
            $record,
            'cancelled',
            $request->user(),
            $request->validated('reason'),
        ));
    }
}
