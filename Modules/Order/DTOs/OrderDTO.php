<?php

declare(strict_types=1);

namespace Modules\Order\DTOs;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Order\Models\Order;

readonly class OrderDTO
{
    public function __construct(
        public ?int $id,
        public ?string $order_number,
        public ?int $user_id,
        public ?float $sub_total,
        public ?int $shipping_id,
        public ?float $total_amount,
        public ?int $quantity,
        public ?string $payment_method,
        public ?string $payment_status,
        public ?string $status,
        public ?int $payer_id,
        public ?string $transaction_reference,
        public ?string $first_name = null,
        public ?string $last_name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $country = null,
        public ?string $city = null,
        public ?string $state = null,
        public ?string $address1 = null,
        public ?string $address2 = null,
        public ?string $post_code = null,
        public ?string $created_at = null,
    ) {}

    public static function fromRequest(Request $request, ?int $id = null, ?Order $existing = null): self
    {
        $validated = $request->validated();

        return new self(
            id: $id,
            order_number: $validated['order_number'] ?? $existing?->order_number,
            user_id: $validated['user_id'] ?? $existing?->user_id,
            sub_total: $validated['sub_total'] ?? $existing?->sub_total,
            shipping_id: $validated['shipping_id'] ?? $existing?->shipping_id,
            total_amount: $validated['total_amount'] ?? $existing?->total_amount,
            quantity: $validated['quantity'] ?? $existing?->quantity,
            payment_method: $validated['payment_method'] ?? $existing?->payment_method,
            payment_status: $validated['payment_status'] ?? $existing?->payment_status,
            status: $validated['status'] ?? $existing?->status,
            payer_id: isset($validated['payer_id']) ? (int) $validated['payer_id'] : $existing?->payer_id,
            transaction_reference: $validated['transaction_reference'] ?? $existing?->transaction_reference,
            first_name: $validated['first_name'] ?? $existing?->first_name,
            last_name: $validated['last_name'] ?? $existing?->last_name,
            email: $validated['email'] ?? $existing?->email,
            phone: $validated['phone'] ?? $existing?->phone,
            country: $validated['country'] ?? $existing?->country,
            city: $validated['city'] ?? $existing?->city,
            state: $validated['state'] ?? $existing?->state,
            address1: $validated['address1'] ?? $existing?->address1,
            address2: $validated['address2'] ?? $existing?->address2,
            post_code: $validated['post_code'] ?? $existing?->post_code,
            created_at: $validated['created_at'] ?? ($existing?->created_at?->format('Y-m-d H:i:s')),
        );
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'] ?? null,
            $data['order_number'] ?? null,
            $data['user_id'] ?? null,
            $data['sub_total'] ?? null,
            $data['shipping_id'] ?? null,
            $data['total_amount'] ?? null,
            $data['quantity'] ?? null,
            $data['payment_method'] ?? null,
            $data['payment_status'] ?? null,
            $data['status'] ?? null,
            isset($data['payer_id']) ? (int) $data['payer_id'] : null,
            $data['transaction_reference'] ?? null,
            first_name: isset($data['first_name']) ? (string) $data['first_name'] : null,
            last_name: isset($data['last_name']) ? (string) $data['last_name'] : null,
            email: isset($data['email']) ? (string) $data['email'] : null,
            phone: isset($data['phone']) ? (string) $data['phone'] : null,
            country: isset($data['country']) ? (string) $data['country'] : null,
            city: isset($data['city']) ? (string) $data['city'] : null,
            state: isset($data['state']) ? (string) $data['state'] : null,
            address1: isset($data['address1']) ? (string) $data['address1'] : null,
            address2: isset($data['address2']) ? (string) $data['address2'] : null,
            post_code: isset($data['post_code']) ? (string) $data['post_code'] : null,
            created_at: isset($data['created_at']) && $data['created_at'] instanceof Carbon
                ? $data['created_at']->format('Y-m-d H:i:s')
                : $data['created_at'] ?? null,
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'order_number' => $this->order_number,
            'user_id' => $this->user_id,
            'sub_total' => $this->sub_total,
            'shipping_id' => $this->shipping_id,
            'total_amount' => $this->total_amount,
            'quantity' => $this->quantity,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'status' => $this->status,
            'payer_id' => $this->payer_id,
            'transaction_reference' => $this->transaction_reference,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'country' => $this->country,
            'city' => $this->city,
            'state' => $this->state,
            'address1' => $this->address1,
            'address2' => $this->address2,
            'post_code' => $this->post_code,
        ], fn (float|int|string|null $v): bool => $v !== null);
    }
}
