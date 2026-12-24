<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The limits of a day hold for every time a piece was begun and for the time spent at it, and not for the time between. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_officer_runs', static function (Blueprint $table): void {
            $table->unsignedInteger('takes')->default(0);
            $table->unsignedInteger('seconds')->default(0);
        });
        // Nobody is at a piece for longer than half an hour, so more than that was time in between.
        DB::statement(<<<'SQL'
            UPDATE strategy_officer_runs SET takes = its.takes, seconds = its.seconds
            FROM (SELECT run_id, sum(takes) AS takes, coalesce(sum(least(1800, greatest(0, extract(epoch FROM ended_at - begun_at)))), 0)::int AS seconds
                  FROM strategy_officer_steps GROUP BY run_id) AS its
            WHERE its.run_id = strategy_officer_runs.id
        SQL);
    }

    public function down(): void
    {
        Schema::table('strategy_officer_runs', static fn (Blueprint $table) => $table->dropColumn(['takes', 'seconds']));
    }
};
