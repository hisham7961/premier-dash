<?php

declare(strict_types=1);

use App\Domain\Platform\Upgrade\MattersInOlderWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One matter that several guardians see is one incident, and what each of them saw is kept apart: who still sees
 * it says when it is over, and nobody is shown the part of another whose figures they may not read. A guardian
 * may have so many minutes and open so many tasks a day. Empty is as before, without a bound of its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_incidents', static function (Blueprint $table): void {
            $table->jsonb('parts')->nullable();
        });
        Schema::table('strategy_guardians', static function (Blueprint $table): void {
            $table->unsignedSmallInteger('minutes_a_day')->nullable();
            $table->unsignedSmallInteger('tasks_a_day')->nullable();
        });
        // What it worked itself. From its beginning to its end others looked as well.
        Schema::table('strategy_guard_runs', static function (Blueprint $table): void {
            $table->unsignedInteger('worked_ms')->default(0);
        });
        DB::statement('ALTER TABLE strategy_guardians ADD CONSTRAINT strategy_guardians_a_day CHECK (minutes_a_day BETWEEN 1 AND 240 AND tasks_a_day BETWEEN 0 AND 50)');
        DB::statement('ALTER TABLE strategy_incidents DROP CONSTRAINT strategy_incidents_verdict');
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_verdict CHECK (verdict IS NULL OR verdict IN ('right', 'false_alarm', 'known', 'not_worth_it'))");
    }

    public function down(): void
    {
        // It knows no parts either: what a guardian of before saw stays, told by that one.
        MattersInOlderWords::forGood();
        // The release before knows three judgements. Known already is the nearest: it was no error, and nobody wants to hear it again.
        DB::table('strategy_incidents')->where('verdict', 'not_worth_it')->update(['verdict' => 'known']);
        DB::statement('ALTER TABLE strategy_incidents DROP CONSTRAINT strategy_incidents_verdict');
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_verdict CHECK (verdict IS NULL OR verdict IN ('right', 'false_alarm', 'known'))");
        DB::statement('ALTER TABLE strategy_guardians DROP CONSTRAINT strategy_guardians_a_day');
        Schema::table('strategy_guard_runs', static fn (Blueprint $table) => $table->dropColumn('worked_ms'));
        Schema::table('strategy_guardians', static fn (Blueprint $table) => $table->dropColumn(['minutes_a_day', 'tasks_a_day']));
        Schema::table('strategy_incidents', static fn (Blueprint $table) => $table->dropColumn('parts'));
    }
};
