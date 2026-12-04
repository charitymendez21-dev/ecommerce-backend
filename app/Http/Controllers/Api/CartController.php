<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Http\Resources\Cart\CartResource;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function show(Request $request): CartResource
    {
        return new CartResource($this->cartService->getForUser($request->user()));
    }

    public function addItem(AddCartItemRequest $request): CartResource
    {
        /** @var User $user */
        $user = $request->user();
        $cart = $this->cartService->addItem(
            $user,
            (int) $request->validated('product_id'),
            (int) $request->validated('quantity'),
        );

        return new CartResource($cart);
    }

    public function updateItem(UpdateCartItemRequest $request, int $item): CartResource
    {
        $cart = $this->cartService->updateItem(
            $request->user(),
            $item,
            (int) $request->validated('quantity'),
        );

        return new CartResource($cart);
    }

    public function removeItem(Request $request, int $item): CartResource
    {
        return new CartResource($this->cartService->removeItem($request->user(), $item));
    }

    public function clear(Request $request): CartResource
    {
        return new CartResource($this->cartService->clear($request->user()));
    }
}
