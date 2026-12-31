<?php

declare(strict_types=1);

return [
    // The shop's nano_ account. Nano is offered at checkout only when this and rpc_url are set.
    'account' => env('NANO_ACCOUNT', ''),

    // JSON-RPC URL of a Nano node. Only read calls are made: receivable, account_history and block_info.
    'rpc_url' => env('NANO_RPC_URL', ''),

    // Currency the order totals are stored in. Has to be one CoinGecko quotes.
    'currency' => env('NANO_CURRENCY', 'USD'),

    'price_url' => env('NANO_PRICE_URL', 'https://api.coingecko.com/api/v3/simple/price'),

    // How long the customer can pay at the quoted price.
    'quote_minutes' => (int) env('NANO_QUOTE_MINUTES', 30),

    // An unpaid order is cancelled this long after the quote expires.
    'grace_minutes' => 10,

    // How long a payment for an already cancelled order is still looked for.
    'late_days' => 7,
];
