<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Of the work of an office most is over after a year, and what is asked for all day is the little that is open: it has
 * an index of its own, that stays as small as the work that is open. The picture of the office and its day ask beside it
 * for what was handed in just now, which is found by its hour. The measures of a month ask for the checks and the
 * runs of that month, and find them by their days and not among those of every month there ever was.
 */
return new class extends Migration
{
    private const INDEXES = [
        'workforce_orders_open' => "workforce_orders (office_id, deployment_id) where stage not in ('completed', 'closed', 'cancelled')",
        'workforce_orders_done' => "workforce_orders (office_id, stage_at) where stage = 'completed'",
        'workforce_checks_of_a_month' => "workforce_checks (office_id, created_at) where moment = 'after'",
        'workforce_runs_of_a_month' => "workforce_runs (office_id, ended_at) where state = 'ended'",
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $on) {
            DB::statement("create index if not exists {$name} on {$on}");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::statement("drop index if exists {$name}");
        }
    }
};
