<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The last movement of an account that tells a balance is found at once, however long ago it was. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX fabric_movements_last_balance ON fabric_movements (connect_source_id, on_day DESC) WHERE gone_at IS NULL AND state = 'booked' AND balance_after IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS fabric_movements_last_balance');
    }
};
