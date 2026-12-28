<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('create index fabric_orders_country_index on fabric_orders (legal_entity_id, country) where country is not null');
    }

    public function down(): void
    {
        DB::statement('drop index if exists fabric_orders_country_index');
    }
};
