<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\AnalyticsDemoDataSeeder;
use Illuminate\Console\Command;
use Modules\Order\Models\Order;
use Modules\Product\Models\Product;
use Modules\User\Models\User;

class GenerateAnalyticsDemoData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'analytics:demo-data {--fresh : Clear existing data first}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate demo data for Analytics Dashboard';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Generating Analytics Dashboard demo data...');

        if ($this->option('fresh')) {
            $this->warn('Clearing existing data...');
            $this->clearExistingData();
        }

        $seeder = new AnalyticsDemoDataSeeder;
        $seeder->setCommand($this);
        $seeder->run();

        $this->info('Demo data generated successfully!');
        $this->line('');
        $this->line('You can now view the Analytics Dashboard with demo data.');
        $this->line('Visit: /admin/analytics');
    }

    private function clearExistingData()
    {
        // Only rows AnalyticsDemoDataSeeder created. Its order numbers hold a
        // microtime with a dot, which real order numbers never do.
        Order::where('order_number', 'like', 'ORD-%.%')->delete();

        User::where('email', 'like', 'user%@demo.com')->delete();

        // Clear demo products
        Product::where('sku', 'like', 'DEMO-%')->delete();

        $this->info('Existing demo data cleared.');
    }
}
