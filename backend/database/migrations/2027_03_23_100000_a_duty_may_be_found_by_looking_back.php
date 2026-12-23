<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day a duty of a period that had already ended was found, and how far back that look went.
 *
 * Until now a duty was only put on the list while its period ran, so what fell due before this
 * platform was in use was on no list, and nothing said that nobody had looked. One found later is not
 * late work: whether it was done is simply not on record, and the day it was found is what tells it
 * from a duty somebody let pass here.
 *
 * Nothing is filled in for the rows there are. Each was found while its period ran.
 */
return new class extends Migration
{
    private const CAUSES = [
        'first_evaluation', 'scheduled', 'evidence', 'review', 'override', 'rule_change', 'fact_change', 'days_off_change',
    ];

    /** Why a status was worked out again: the look back found it, or somebody took it up since. */
    private const ADDED = ['look_back', 'taken_up'];

    public function up(): void
    {
        $this->causesAre([...self::CAUSES, ...self::ADDED]);

        Schema::table('legal_obligations', function (Blueprint $table) {
            $table->date('looked_back_on')->nullable();
        });

        Schema::table('legal_monitoring_runs', function (Blueprint $table) {
            $table->date('looked_from')->nullable();
        });

        // Its period was over by then, or the day it was due. What followed from something that
        // happened has no period, and may have no day either.
        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligations
            ADD CONSTRAINT legal_obligations_looked_back_once_it_was_over
                CHECK (looked_back_on IS NULL OR COALESCE(COALESCE(period_end, due_on) < looked_back_on, recurrence = 'event_driven'))
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legal_monitoring_runs
            ADD CONSTRAINT legal_monitoring_runs_only_a_look_back_says_from_when
                CHECK (looked_from IS NULL OR subject = 'look_back')
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_monitoring_runs DROP CONSTRAINT IF EXISTS legal_monitoring_runs_only_a_look_back_says_from_when');
        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_looked_back_once_it_was_over');

        Schema::table('legal_monitoring_runs', fn (Blueprint $table) => $table->dropColumn('looked_from'));
        Schema::table('legal_obligations', fn (Blueprint $table) => $table->dropColumn('looked_back_on'));

        // A history row may not be rewritten, so where one of the new words was used the list keeps them.
        if (! DB::table('legal_obligation_evaluations')->whereIn('cause', self::ADDED)->exists()) {
            $this->causesAre(self::CAUSES);
        }
    }

    /** @param  list<string>  $causes */
    private function causesAre(array $causes): void
    {
        $words = "'".implode("', '", $causes)."'";

        DB::statement('ALTER TABLE legal_obligation_evaluations DROP CONSTRAINT IF EXISTS legal_obligation_evaluations_cause_known');
        DB::statement("ALTER TABLE legal_obligation_evaluations ADD CONSTRAINT legal_obligation_evaluations_cause_known CHECK (cause IN ({$words}))");
    }
};
