<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An audit of the past says what it is about: the tax on sales, as every one before it, or the tax on
 * purchases, the tax held back from suppliers, the tax on profit, or what the law of each year asked for.
 *
 * Those but the first are long work that a job carries, so a run says what it has cost in time and
 * whether the job gave up on it. A period keeps what was set beside what, by its rows and days only: no
 * amount and nothing anybody typed.
 */
return new class extends Migration
{
    private const SUBJECTS = ['sales_tax', 'purchase_tax', 'withholding_tax', 'profit_tax', 'duties'];

    private const FREQUENCIES = ['month', 'quarter', 'year'];

    private const TYPES = [
        'recorded_tax_differs_from_rule_in_force', 'several_rule_versions_cover_the_period', 'sales_without_a_decided_rate',
        'period_precedes_mirrored_history', 'period_precedes_formation',
    ];

    private const NEW_TYPES = [
        'purchase_tax_at_no_rate_in_force', 'tax_on_record_differs_from_the_rules_of_then', 'nothing_on_record_of_a_tax',
        'suppliers_without_a_country', 'nothing_shows_a_duty_was_met', 'duty_met_after_its_last_day',
    ];

    public function up(): void
    {
        Schema::table('legal_audit_runs', function (Blueprint $table): void {
            $table->string('subject', 24)->default('sales_tax');
            $table->unsignedBigInteger('milliseconds_spent')->default(0);
            // The job that carries it failed and will not try again by itself.
            $table->timestampTz('stopped_at')->nullable();
        });

        Schema::table('legal_audit_periods', function (Blueprint $table): void {
            $table->jsonb('compared')->nullable();
        });

        $this->isOneOf('legal_audit_runs', 'legal_audit_runs_subject_known', 'subject', self::SUBJECTS);
        $this->isOneOf('legal_audit_runs', 'legal_audit_runs_frequency_known', 'period_frequency', [...self::FREQUENCIES, 'financial_year']);
        $this->isOneOf('legal_audit_findings', 'legal_audit_findings_type_known', 'finding_type', [...self::TYPES, ...self::NEW_TYPES]);

        DB::statement(<<<'SQL'
            ALTER TABLE legal_audit_runs
            ADD CONSTRAINT legal_audit_runs_only_an_open_one_stopped
                CHECK (stopped_at IS NULL OR state = 'open')
        SQL);
    }

    public function down(): void
    {
        // What was found about another subject has no place in the tables as they were.
        DB::table('legal_audit_runs')->where('subject', '!=', 'sales_tax')->orWhere('period_frequency', 'financial_year')->delete();
        DB::table('legal_audit_findings')->whereIn('finding_type', self::NEW_TYPES)->delete();
        DB::statement('ALTER TABLE legal_audit_runs DROP CONSTRAINT IF EXISTS legal_audit_runs_only_an_open_one_stopped');
        DB::statement('ALTER TABLE legal_audit_runs DROP CONSTRAINT IF EXISTS legal_audit_runs_subject_known');

        $this->isOneOf('legal_audit_runs', 'legal_audit_runs_frequency_known', 'period_frequency', self::FREQUENCIES);
        $this->isOneOf('legal_audit_findings', 'legal_audit_findings_type_known', 'finding_type', self::TYPES);

        Schema::table('legal_audit_periods', fn (Blueprint $table) => $table->dropColumn('compared'));
        Schema::table('legal_audit_runs', fn (Blueprint $table) => $table->dropColumn(['subject', 'milliseconds_spent', 'stopped_at']));
    }

    /** @param  list<string>  $words */
    private function isOneOf(string $table, string $name, string $column, array $words): void
    {
        $list = "'".implode("', '", $words)."'";

        DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$column} IN ({$list}))");
    }
};
