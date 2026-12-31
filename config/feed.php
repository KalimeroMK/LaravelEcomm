<?php

declare(strict_types=1);

use Modules\Product\Models\Product;

return [
    'feeds' => [
        'main' => [
            'items' => [Product::class, 'getFeedItems'],
            'url' => '/feed',
            'title' => env('APP_NAME', 'Laravel'),
            'description' => 'The latest products.',
            'language' => 'en-US',
            'image' => '',
            'format' => 'atom',
            'view' => 'feed::atom',
            'type' => '',
            'contentType' => '',
        ],
    ],
];
