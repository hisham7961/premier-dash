<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Every amount that came in is asked for what took it back, and that is one look and not a walk through the account. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX fabric_movements_reverses_key_index ON fabric_movements (connect_source_id, reverses_key) WHERE reverses_key IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX fabric_movements_reverses_key_index');
    }
};
