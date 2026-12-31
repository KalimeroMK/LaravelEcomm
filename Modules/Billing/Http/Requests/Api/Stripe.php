<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Requests\Api;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Modules\Core\Http\Requests\CoreRequest;

class Stripe extends CoreRequest
{
    /**
     * The amount and currency are never read from the request.
     *
     * @return array<string, array<int, string|Exists>>
     */
    public function rules(): array
    {
        return [
            'order_id' => [
                'required',
                'integer',
                Rule::exists('orders', 'id')->where('user_id', $this->user()?->id),
            ],
            'stripeToken' => ['required', 'string'],
        ];
    }
}
