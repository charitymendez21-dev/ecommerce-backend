<?php

namespace App\Http\Controllers\Api;

use App\Events\OrderPlaced;
use App\Exceptions\CheckoutInventoryException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderTotalsCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly OrderTotalsCalculator $totals,
    ) {}

    public function summary(Request $request)
    {
        $cart = $this->cartService->getForUser($request->user());
        $lines = $cart->items->map(fn ($item): array => [
            'unit_price' => $this->cartService->unitPrice($item->product),
            'quantity' => $item->quantity,
        ]);

        return response()->json([
            'data' => [
                ...$this->totals->calculate($lines),
                'currency' => config('shop.currency'),
                'items' => $cart->item_count,
            ],
        ]);
    }

    public function store(CheckoutRequest $request): JsonResponse
    {
        try {
            $order = $this->checkoutService->placeOrder($request->user(), $request->validated());
        } catch (CheckoutInventoryException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'problems' => $exception->problems,
            ], 422);
        }

        event(new OrderPlaced($order));

        return (new OrderResource($order))->response()->setStatusCode(201);
    }
}
