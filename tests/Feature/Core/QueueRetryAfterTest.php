<?php

declare(strict_types=1);

test('redis retry_after exceeds every horizon supervisor timeout', function () {
    $timeouts = collect([config('horizon.defaults'), ...array_values(config('horizon.environments'))])
        ->flatMap(fn (array $supervisors) => array_column($supervisors, 'timeout'));

    expect($timeouts)->not->toBeEmpty()
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan($timeouts->max());
});
