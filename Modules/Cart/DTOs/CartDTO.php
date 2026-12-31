<?php

declare(strict_types=1);

namespace Modules\Cart\DTOs;

use Illuminate\Http\Request;
use Modules\Cart\Models\Cart;
use Modules\Product\Models\Product;

readonly class CartDTO
{
    public function __construct(
        public ?int $id,
        public ?int $product_id,
        public ?int $quantity,
        public ?int $user_id,
        public ?float $price,
        public ?string $session_id,
        public ?float $amount,
        public ?int $order_id
    ) {}

    public static function fromRequest(Request $request, ?int $id = null, ?Cart $existing = null): self
    {
        $data = $request->validated();

        $product = isset($data['slug'])
            ? Product::where('slug', $data['slug'])->first()
            : Product::find($data['product_id'] ?? $existing?->product_id);

        // Always priced from the product, so a changed product or quantity
        // cannot keep the old line's price or amount.
        $price = $product?->price ?? $existing?->price;
        $quantity = (int) ($data['quantity'] ?? $existing?->quantity ?? 1);
        $amount = $price === null ? null : $price * $quantity;

        return new self(
            $id,
            $product?->id ?? $existing?->product_id,
            $quantity,
            $data['user_id'] ?? $existing?->user_id ?? auth()->id(),
            $price,
            $data['session_id'] ?? $existing?->session_id ?? session()->getId(),
            $amount,
            $data['order_id'] ?? $existing?->order_id,
        );
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'] ?? null,
            $data['product_id'] ?? null,
            $data['quantity'] ?? null,
            $data['user_id'] ?? null,
            $data['price'] ?? null,
            $data['session_id'] ?? null,
            $data['amount'] ?? null,
            $data['order_id'] ?? null
        );
    }
}
