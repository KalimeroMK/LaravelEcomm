<?php

declare(strict_types=1);

namespace Modules\Cart\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Cart\DTOs\CartDTO;
use Modules\Cart\Repository\CartRepository;

readonly class UpdateCartItemsAction
{
    public function __construct(
        private CartRepository $repository,
        private UpdateCartAction $updateCartAction
    ) {}

    public function execute(Request $request): void
    {
        if ($request->has('quantity') && $request->has('qty_id')) {
            foreach ($request->input('quantity') as $k => $qty) {
                $id = $request->input('qty_id')[$k] ?? null;

                // A negative line would lower the total of the whole cart.
                if ($id === null || (int) $qty < 1) {
                    continue;
                }

                $cart = $this->repository->findById($id);

                if (! $cart || $cart->order_id !== null) {
                    continue;
                }

                // Only touch rows owned by the current visitor (user or guest session).
                $owns = Auth::check()
                    ? $cart->user_id === Auth::id()
                    : ($cart->user_id === null && $cart->session_id === session()->getId());

                if (! $owns) {
                    continue;
                }

                $updateDto = new CartDTO(
                    id: $cart->id,
                    product_id: $cart->product_id,
                    quantity: (int) $qty,
                    user_id: $cart->user_id,
                    price: $cart->price,
                    session_id: session()->getId(),
                    amount: $cart->price * (int) $qty,
                    order_id: $cart->order_id,
                );

                $this->updateCartAction->execute($updateDto);
            }
        }
    }
}
