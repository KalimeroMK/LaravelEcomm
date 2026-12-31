<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Only MySQL/MariaDB, for the reason given in 2026_09_26_100000_add_refunded_order_statuses.
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cod','paypal','stripe','nano') NOT NULL DEFAULT 'cod'");
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cod','paypal','stripe') NOT NULL DEFAULT 'cod'");
    }
};
