<?php

declare(strict_types=1);

namespace Modules\Cart\Rules;

use Illuminate\Contracts\Validation\Rule;
use Modules\Product\Models\Product;

class ProductStockRule implements Rule
{
    public function passes($attribute, $value): bool
    {
        $product = Product::whereSlug(request()->input('slug'))->first();

        return ! $product || ! $product->requiresShipping() || $product->stock >= (int) $value;
    }

    public function message(): string
    {
        return 'Out of stock, You can add other products';
    }
}
