<?php

declare(strict_types=1);

use App\Console\Commands\OptimizePerformance;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

test('optimize performance command goes through the database tables', function () {
    $command = app(OptimizePerformance::class);
    $command->setLaravel(app());

    $buffer = new BufferedOutput;
    $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer));

    // Only the database step: the full command also clears and rebuilds the
    // framework caches on disk, which would leak into the other tests.
    (new ReflectionMethod($command, 'optimizeDatabase'))->invoke($command);

    expect($buffer->fetch())
        ->toContain('table: users')
        ->not->toContain('table: migrations')
        ->toContain('Database optimization completed');
});
