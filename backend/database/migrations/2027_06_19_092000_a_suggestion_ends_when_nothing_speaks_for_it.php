<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A market or a gap the server suggested leaves the list by itself, without a person who decided it. */
return new class extends Migration
{
    private const DECIDED = ['strategy_markets' => 'followed', 'strategy_market_gaps' => 'confirmed'];

    public function up(): void
    {
        foreach (self::DECIDED as $table => $taken) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_state_known, ADD CONSTRAINT {$table}_state_known CHECK (state IN ('suggested', '{$taken}', 'set_aside', 'gone'))");
        }
    }

    public function down(): void
    {
        foreach (self::DECIDED as $table => $taken) {
            DB::table($table)->where('state', 'gone')->update(['state' => 'suggested']);
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_state_known, ADD CONSTRAINT {$table}_state_known CHECK (state IN ('suggested', '{$taken}', 'set_aside'))");
        }
    }
};
