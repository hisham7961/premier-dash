<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Two records that were held for one order and are not have nothing to agree about: their question ends in a state of its own. */
return new class extends Migration
{
    public function up(): void
    {
        self::known("'open', 'decided', 'agreed', 'overtaken', 'gone', 'apart'");
    }

    public function down(): void
    {
        DB::table('fabric_conflicts')->where('state', 'apart')->update(['state' => 'overtaken']);
        self::known("'open', 'decided', 'agreed', 'overtaken', 'gone'");
    }

    private static function known(string $states): void
    {
        DB::statement("ALTER TABLE fabric_conflicts DROP CONSTRAINT fabric_conflicts_state_known, ADD CONSTRAINT fabric_conflicts_state_known CHECK (state IN ({$states}))");
    }
};
