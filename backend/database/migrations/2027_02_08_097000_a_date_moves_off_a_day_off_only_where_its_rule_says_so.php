<?php

declare(strict_types=1);

use App\Models\LegalMonitoringRun;
use App\Models\LegalObligationEvaluation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day a deadline would have fallen on, kept beside the day its own rule moved it to.
 *
 * Which rule moved it is the version already named beside the date: nothing else may.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->date('due_moved_from')->nullable()->after('due_on');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligations ADD CONSTRAINT legal_obligations_moved_date_is_dated CHECK (
                coalesce(due_moved_from IS NULL OR (due_rule_version_id IS NOT NULL AND due_moved_from <> due_on), false)
            )
        SQL);

        $this->causes('legal_monitoring_runs', LegalMonitoringRun::CAUSES);
        $this->causes('legal_obligation_evaluations', LegalObligationEvaluation::CAUSES);
    }

    public function down(): void
    {
        // Not valid for what is already there: a look that was taken for this reason stays on record.
        $this->causes('legal_monitoring_runs', array_diff(LegalMonitoringRun::CAUSES, [LegalMonitoringRun::BY_DAYS_OFF]), 'NOT VALID');
        $this->causes('legal_obligation_evaluations', array_diff(LegalObligationEvaluation::CAUSES, [LegalObligationEvaluation::DAYS_OFF_CHANGE]), 'NOT VALID');

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_moved_date_is_dated');
        Schema::table('legal_obligations', fn (Blueprint $table) => $table->dropColumn('due_moved_from'));
    }

    /** @param  array<array-key, string>  $known */
    private function causes(string $table, array $known, string $how = ''): void
    {
        $list = implode(', ', array_map(static fn (string $cause): string => "'{$cause}'", array_values($known)));

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_cause_known");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_cause_known CHECK (cause IN ({$list})) {$how}");
    }
};
