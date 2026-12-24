<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the research of a company may take, what it took, and who stopped it.
 *
 * A budget is a version: what it says is never changed, and a new one takes the place of the old. What it
 * allows in money is kept to by the ledger of models, which has one row for every paid call.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_budgets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // What of the company's research it is for. Empty is all of it.
            $table->string('module', 32)->nullable();
            // A row of `strategy_watchlists`. It outlives the list, because what was spent stays spent.
            $table->unsignedBigInteger('watchlist_id')->nullable();
            $table->string('provider', 48)->nullable();
            $table->unsignedInteger('version');
            $table->string('state', 16)->default('waiting');

            // As it was asked for, and in the currency providers charge in, at the rate of the day it was asked.
            $table->char('currency', 3)->default('USD');
            $table->decimal('month_money', 14, 6)->nullable();
            $table->decimal('day_money', 14, 6)->nullable();
            $table->decimal('run_money', 14, 6)->nullable();
            $table->decimal('month_usd', 14, 6)->nullable();
            $table->decimal('day_usd', 14, 6)->nullable();
            $table->decimal('run_usd', 14, 6)->nullable();
            $table->date('rate_on')->nullable();
            $table->jsonb('paid_sources')->default('[]');

            // unit => window => how much
            $table->jsonb('limits')->default('{}');
            $table->unsignedInteger('max_age_seconds')->nullable();
            $table->unsignedSmallInteger('priority')->default(5);
            // By the company's own clock, for work nobody asked for. From ten to six runs through the night.
            $table->unsignedSmallInteger('from_hour')->nullable();
            $table->unsignedSmallInteger('until_hour')->nullable();
            $table->string('when_used_up', 16)->default('pause');
            $table->date('until')->nullable();
            $table->text('because')->nullable();

            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();

            $table->index(['legal_entity_id', 'state']);
            foreach (['asked_by', 'approval_id', 'decided_by', 'ended_by'] as $points) {
                $table->index($points);
            }
        });

        $for = "legal_entity_id, coalesce(module, ''), coalesce(watchlist_id, 0), coalesce(provider, '')";
        DB::statement("CREATE UNIQUE INDEX research_budgets_one_version ON research_budgets ({$for}, version)");
        DB::statement("CREATE UNIQUE INDEX research_budgets_one_in_force ON research_budgets ({$for}) WHERE state = 'in_force'");
        DB::statement("CREATE UNIQUE INDEX research_budgets_one_waiting ON research_budgets ({$for}) WHERE state = 'waiting'");
        DB::statement("ALTER TABLE research_budgets
            ADD CONSTRAINT research_budgets_state_known CHECK (state IN ('waiting', 'in_force', 'refused', 'withdrawn', 'replaced', 'ended')),
            ADD CONSTRAINT research_budgets_used_up_known CHECK (when_used_up IN ('pause', 'free', 'queue', 'ask')),
            ADD CONSTRAINT research_budgets_money_is_some CHECK (month_money > 0 AND month_usd > 0 AND day_money > 0 AND run_money > 0),
            ADD CONSTRAINT research_budgets_money_has_a_month CHECK (num_nonnulls(month_money, month_usd) IN (0, 2) AND (month_money IS NOT NULL OR num_nonnulls(day_money, day_usd, run_money, run_usd) = 0)),
            ADD CONSTRAINT research_budgets_hours CHECK (num_nonnulls(from_hour, until_hour) IN (0, 2) AND from_hour < 24 AND until_hour < 24 AND from_hour <> until_hour),
            ADD CONSTRAINT research_budgets_priority CHECK (priority BETWEEN 1 AND 9),
            ADD CONSTRAINT research_budgets_decided CHECK (state <> 'in_force' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_research_budget_says_what_it_said() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (to_jsonb(NEW) - ARRAY['state', 'approval_id', 'decided_by', 'decided_at', 'ended_by', 'ended_at', 'updated_at'])
                    IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['state', 'approval_id', 'decided_by', 'decided_at', 'ended_by', 'ended_at', 'updated_at']) THEN
                    RAISE EXCEPTION 'a research budget is not changed, a new version takes its place' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER research_budgets_are_kept BEFORE UPDATE ON research_budgets FOR EACH ROW EXECUTE FUNCTION premier_research_budget_says_what_it_said();
            SQL);

        // One row for each day, run and unit, counted up.
        Schema::create('research_usage', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('module', 32);
            $table->unsignedBigInteger('watchlist_id')->default(0);
            $table->string('run_key', 80);
            // The company's own day.
            $table->date('day');
            $table->string('unit', 24);
            // Who answered, where that is known.
            $table->string('provider', 48)->default('');
            $table->unsignedBigInteger('amount')->default(0);
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'day', 'unit', 'run_key', 'module', 'watchlist_id', 'provider'], 'research_usage_one_row');
            $table->index(['legal_entity_id', 'run_key', 'unit']);
        });

        Schema::create('research_pauses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('what', 16);
            // By a person, or by a budget that was used up and says to stop or to ask.
            $table->string('cause', 16)->default('person');
            $table->string('module', 32)->nullable();
            $table->foreignId('research_budget_id')->nullable()->constrained('research_budgets')->restrictOnDelete();
            $table->text('because')->nullable();
            $table->foreignId('paused_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('paused_at');
            $table->foreignId('resumed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resumed_at')->nullable();
            $table->timestampsTz();

            $table->index('research_budget_id');
            $table->index('paused_by');
            $table->index('resumed_by');
        });
        DB::statement("ALTER TABLE research_pauses ADD CONSTRAINT research_pauses_what_known CHECK (what IN ('reading', 'research')),
            ADD CONSTRAINT research_pauses_cause_known CHECK (cause IN ('person', 'used_up', 'asks')),
            ADD CONSTRAINT research_pauses_somebody_or_a_budget CHECK (CASE WHEN cause = 'person' THEN paused_by IS NOT NULL ELSE research_budget_id IS NOT NULL END)");
        DB::statement("CREATE UNIQUE INDEX research_pauses_one_open ON research_pauses (legal_entity_id, (cause = 'person'), coalesce(module, '')) WHERE resumed_at IS NULL");

        // Over several companies together, beside what each of them may take by itself.
        Schema::create('research_ceilings', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->boolean('reaches_all')->default(false);
            $table->string('module', 32)->nullable();
            $table->string('provider', 48)->nullable();
            $table->decimal('month_usd', 14, 6)->nullable();
            $table->unsignedBigInteger('month_pages')->nullable();
            $table->boolean('is_on')->default(true);
            $table->text('because')->nullable();
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index('set_by');
        });
        DB::statement('ALTER TABLE research_ceilings
            ADD CONSTRAINT research_ceilings_bounds_something CHECK (num_nonnulls(month_usd, month_pages) > 0),
            ADD CONSTRAINT research_ceilings_money_is_some CHECK (month_usd > 0)');

        Schema::create('research_ceiling_companies', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('research_ceiling_id')->constrained('research_ceilings')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();

            $table->unique(['research_ceiling_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });
    }

    public function down(): void
    {
        foreach (['research_ceiling_companies', 'research_ceilings', 'research_pauses', 'research_usage', 'research_budgets'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS premier_research_budget_says_what_it_said()');
    }
};
