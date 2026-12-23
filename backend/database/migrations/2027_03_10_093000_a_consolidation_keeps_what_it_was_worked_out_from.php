<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One consolidation as it was worked out, with every part of every figure.
 *
 * The books move and the policy may be replaced, and a report somebody relied on has to stay what it
 * was. So a run keeps the versions it used, the rates it used, each line with its three columns, and
 * each part of each line with the amount in the company's own currency, the rate and the share.
 *
 * Amounts are kept unrounded. A mirrored amount has six places and a rate twelve, a share adds eight
 * more, and rounding any of them would make the parts disagree with the line they add up to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consolidation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_group_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('reach', 16);
            $table->jsonb('reach_ids')->default('[]');
            $table->date('period_from');
            $table->date('period_to');
            $table->string('state', 16)->default('queued');
            // The versions that governed it. A later one changes nothing here.
            $table->foreignId('consolidation_structure_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('consolidation_policy_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('consolidation_chart_id')->nullable()->constrained()->nullOnDelete();
            $table->char('currency_code', 3)->nullable();
            // Of what was asked and by which versions, so the same question asked twice is one run.
            $table->char('asked_digest', 64);
            $table->jsonb('withheld')->default('[]');
            $table->jsonb('totals')->nullable();
            $table->jsonb('reconciliation')->nullable();
            $table->jsonb('coverage')->nullable();
            $table->boolean('is_complete')->nullable();
            $table->boolean('is_reconciled')->nullable();
            $table->char('digest', 64)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->string('failure', 255)->nullable();
            $table->timestampsTz();
            $table->index(['consolidation_group_id', 'created_at']);
            $table->index('asked_digest');
        });
        $this->check('consolidation_runs', 'kind_known', "kind in ('combined', 'formal')");
        $this->check('consolidation_runs', 'reach_known', "reach in ('company', 'companies', 'connection', 'connections', 'group')");
        // The formal consolidation is of the group or it is not one.
        $this->check('consolidation_runs', 'formal_is_of_the_group', "kind <> 'formal' or reach = 'group'");
        $this->check('consolidation_runs', 'state_known', "state in ('queued', 'running', 'completed', 'withheld', 'failed')");
        $this->check('consolidation_runs', 'period_in_order', 'period_to >= period_from');
        $this->check('consolidation_runs', 'withheld_says_why', "state <> 'withheld' or withheld <> '[]'::jsonb");
        $this->check('consolidation_runs', 'completed_is_sealed', "state <> 'completed' or (digest is not null and is_complete is not null and is_reconciled is not null)");

        Schema::create('consolidation_run_companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('method', 16);
            $table->decimal('ownership', 9, 6)->nullable();
            // How much of each of its figures was taken in, as a percentage.
            $table->decimal('share', 9, 6);
            $table->char('currency_code', 3)->nullable();
            $table->timestampTz('books_read_at')->nullable();
            $table->boolean('is_complete')->default(false);
            $table->jsonb('coverage')->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_run_id', 'company_id'], 'consolidation_run_companies_once');
            $table->index('company_id');
        });

        Schema::create('consolidation_run_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->char('from_currency', 3);
            $table->char('to_currency', 3);
            $table->string('basis', 20);
            // A day, or a month for an average.
            $table->string('period', 10);
            $table->decimal('rate', 28, 12)->nullable();
            // How many days an average was taken over.
            $table->unsignedSmallInteger('days')->default(1);
            // The first day no rate was recorded for, where there is no rate.
            $table->date('missing_on')->nullable();
            $table->timestampsTz();
            $table->unique(['consolidation_run_id', 'company_id', 'from_currency', 'basis', 'period'], 'consolidation_run_rates_once');
        });
        $this->check('consolidation_run_rates', 'basis_known', "basis in ('closing', 'monthly_average', 'transaction_date')");
        $this->check('consolidation_run_rates', 'missing_says_when', '(rate is null) = (missing_on is not null)');

        Schema::create('consolidation_run_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_run_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('section', 24);
            $table->string('line_key', 96);
            $table->string('code', 32)->nullable();
            $table->string('label', 255);
            $table->string('label_ar', 255);
            $table->decimal('companies_amount', 60, 30)->nullable();
            $table->decimal('eliminations_amount', 60, 30)->nullable();
            $table->decimal('adjustments_amount', 60, 30)->nullable();
            $table->decimal('amount', 60, 30)->nullable();
            // Why a column has no figure, as codes with what they name.
            $table->jsonb('missing')->default('[]');
            $table->unsignedInteger('part_count')->default(0);
            $table->timestampsTz();
            $table->unique(['consolidation_run_id', 'line_key'], 'consolidation_run_lines_once');
        });

        Schema::create('consolidation_run_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consolidation_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consolidation_run_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('side', 16);
            $table->string('kind', 24);
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('account_odoo_id')->nullable();
            $table->string('account_code', 32)->nullable();
            $table->string('account_name', 255)->nullable();
            // As it was when it was read. An account whose type changed in Odoo is two parts.
            $table->string('account_type', 64)->nullable();
            $table->char('local_currency', 3)->nullable();
            $table->decimal('local_amount', 30, 6)->nullable();
            $table->string('basis', 20)->nullable();
            // Where one rate was used. Where several were, each is a step.
            $table->decimal('rate', 28, 12)->nullable();
            $table->decimal('share', 9, 6)->nullable();
            $table->decimal('amount', 60, 30)->nullable();
            $table->jsonb('missing')->default('[]');
            $table->jsonb('steps')->default('[]');
            $table->foreignId('consolidation_match_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('consolidation_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();
            $table->index(['consolidation_run_line_id', 'position']);
            $table->index('consolidation_run_id');
        });
        $this->check('consolidation_run_parts', 'side_known', "side in ('companies', 'eliminations', 'adjustments')");
        $this->check('consolidation_run_parts', 'nothing_is_not_nought', "amount is not null or missing <> '[]'::jsonb");
    }

    public function down(): void
    {
        foreach ([
            'consolidation_run_parts', 'consolidation_run_lines', 'consolidation_run_rates', 'consolidation_run_companies', 'consolidation_runs',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement("alter table {$table} add constraint {$table}_{$name} check ({$expression})");
    }
};
