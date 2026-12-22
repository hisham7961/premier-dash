<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an approved penalty rule came to for one risk, kept with everything needed to do it again.
 *
 * A row holds what was put to the rule (how late, how much was unpaid, how many times) and which
 * version of the rule was asked. The version cannot be edited once it has been in force, so the
 * same row worked out again years later, after the law has moved on, has to give the same figure.
 * The figure is stored beside them so that "the same" can be checked and not assumed.
 *
 * Rows are only added. A new estimate is a new row, and the risk carries the latest.
 *
 * The rule goes on the risk as well, in a column of its own. `legal_rule_version_id` is the rule
 * that makes the conduct a breach; this is the one that prices it, and they are often two rules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_penalty_estimates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_risk_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('legal_rule_version_id')->constrained('legal_rule_versions')->restrictOnDelete();

            // The day whose law was asked. A breach is priced by the rule of its own day.
            $table->date('governed_on');

            $table->date('late_from')->nullable();
            $table->date('late_until')->nullable();
            $table->unsignedInteger('times')->nullable();
            $table->decimal('base_amount', 20, 6)->nullable();
            $table->char('base_currency', 3)->nullable();

            $table->decimal('low', 20, 6);
            $table->decimal('high', 20, 6);
            $table->char('currency', 3);
            $table->jsonb('working');

            // Which reading of a schedule produced it. A change to how a schedule is read is a new
            // number here, and an old row says it was worked out the old way.
            $table->string('method_version', 16);

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreign(['legal_risk_id', 'legal_entity_id'], 'legal_penalty_estimates_risk_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_risks')->cascadeOnDelete();
            $table->index(['legal_risk_id', 'id'], 'legal_penalty_estimates_by_risk');
        });

        foreach ([
            'runs_low_to_high' => 'low >= 0 AND low <= high',
            'is_late_forwards' => '(late_from IS NULL) = (late_until IS NULL) AND (late_from IS NULL OR late_until > late_from)',
            'base_has_a_currency' => '(base_amount IS NULL) = (base_currency IS NULL) AND (base_amount IS NULL OR base_amount >= 0)',
            'counts_something' => 'times IS NULL OR times > 0',
        ] as $name => $rule) {
            DB::statement('ALTER TABLE legal_penalty_estimates ADD CONSTRAINT legal_penalty_estimates_'.$name.' CHECK ('.$rule.')');
        }

        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->foreignId('penalty_rule_version_id')->nullable()
                ->constrained('legal_rule_versions')->restrictOnDelete();
        });

        // A figure a rule was asked for is an estimate. The moment an authority imposes something
        // the basis changes, and the rule is no longer where the number came from.
        DB::statement(<<<'SQL'
            ALTER TABLE legal_risks ADD CONSTRAINT legal_risks_a_priced_penalty_is_an_estimate
            CHECK (penalty_rule_version_id IS NULL OR penalty_basis = 'expected')
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS legal_risks_a_priced_penalty_is_an_estimate');

        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('penalty_rule_version_id');
        });

        Schema::dropIfExists('legal_penalty_estimates');
    }
};
