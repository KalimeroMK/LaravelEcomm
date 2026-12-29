<?php

declare(strict_types=1);

use App\Console\Commands\OptimizePerformance;
use Illuminate\Console\OutputStyle;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\Reporting\Jobs\ProcessScheduledReportJob;
use Modules\User\Models\User;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

test('optimize performance goes through the database tables', function () {
    $buffer = new BufferedOutput;
    $command = app(OptimizePerformance::class);
    $command->setLaravel(app());
    $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer));

    // Only the database step: the full command rebuilds the caches on disk.
    (new ReflectionMethod($command, 'optimizeDatabase'))->invoke($command);

    expect($buffer->fetch())
        ->toContain('table: users')
        ->not->toContain('table: migrations');
});

test('fresh demo data keeps real users and orders', function () {
    $user = User::factory()->create(['email' => 'real@example.com']);
    $order = Order::factory()->create(['user_id' => $user->id, 'order_number' => 'ORD-20261229-ABC123']);

    $this->artisan('analytics:demo-data')->assertSuccessful();

    $demoUser = User::where('email', 'like', 'user%@demo.com')->firstOrFail();
    $demoOrder = Order::where('order_number', 'like', 'ORD-%.%')->firstOrFail();
    $demoProduct = Product::where('sku', 'like', 'DEMO-%')->firstOrFail();

    $this->artisan('analytics:demo-data', ['--fresh' => true])->assertSuccessful();

    $this->assertModelExists($user);
    $this->assertModelExists($order);
    $this->assertDatabaseMissing('users', ['email' => $demoUser->email]);
    $this->assertDatabaseMissing('orders', ['order_number' => $demoOrder->order_number]);
    $this->assertDatabaseMissing('products', ['sku' => $demoProduct->sku]);
});

test('queue retry_after is longer than the report job timeout', function (string $connection) {
    $timeout = (new ReflectionClass(ProcessScheduledReportJob::class))->getDefaultProperties()['timeout'];

    expect(config("queue.connections.{$connection}.retry_after"))->toBeGreaterThan($timeout);
})->with(['database', 'redis']);
