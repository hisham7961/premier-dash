<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The plans of a company. What a plan says stands in its versions; one that was handed in for approval is not
 * changed any more, and the approved one is what everything later is measured against.
 *
 * A theme, an objective, a key result and an initiative keep their key from version to version. How far each has
 * come is told by its key, beside the versions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_plans', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('name', 200);
            $table->string('state', 16)->default('draft');
            // Another way to the same end. Of plans that belong together one is in force at a time.
            $table->unsignedBigInteger('instead_of_id')->nullable();
            // What somebody asked for, where the plan began with a question.
            $table->jsonb('question')->nullable();
            $table->unsignedBigInteger('in_force_version_id')->nullable();
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decided_because')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state']);
            foreach (['instead_of_id', 'in_force_version_id', 'started_by', 'decided_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['instead_of_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_plans')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_plans
            ADD CONSTRAINT strategy_plans_state_known CHECK (state IN ('draft', 'in_force', 'replaced', 'ended')),
            ADD CONSTRAINT strategy_plans_in_force_with_a_version CHECK (state <> 'in_force' OR in_force_version_id IS NOT NULL),
            ADD CONSTRAINT strategy_plans_ended_by_somebody CHECK (state <> 'ended' OR (decided_by IS NOT NULL AND decided_because IS NOT NULL)),
            ADD CONSTRAINT strategy_plans_not_instead_of_itself CHECK (instead_of_id <> id)");

        Schema::create('strategy_plan_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_plan_id');
            $table->unsignedInteger('version');
            $table->string('state', 16)->default('draft');
            $table->string('origin', 16);
            $table->unsignedBigInteger('written_on_id')->nullable();
            // Counted up with every save of a draft, so that two people do not write over each other.
            $table->unsignedInteger('revision')->default(1);
            $table->string('name', 200);
            $table->string('language', 2);
            $table->text('summary')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            foreach (['countries', 'segment_keys', 'offer_keys', 'themes', 'assumptions', 'risks', 'steps', 'reasons', 'analyses', 'law_marks'] as $list) {
                $table->jsonb($list)->default('[]');
            }
            $table->text('because')->nullable();
            $table->text('trade_off')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->char('digest', 64)->nullable();
            $table->foreignId('made_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('writers')->default('[]');
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();
            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['id', 'strategy_plan_id']);
            $table->unique(['strategy_plan_id', 'version']);
            foreach (['legal_entity_id', 'written_on_id', 'owner_id', 'profile_version_id', 'made_by', 'approval_id', 'submitted_by', 'decided_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['strategy_plan_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_plans')->restrictOnDelete();
            $table->foreign(['written_on_id', 'strategy_plan_id'])->references(['id', 'strategy_plan_id'])->on('strategy_plan_versions')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_plan_versions
            ADD CONSTRAINT strategy_plan_versions_state_known CHECK (state IN ('draft', 'waiting', 'in_force', 'replaced', 'refused', 'left')),
            ADD CONSTRAINT strategy_plan_versions_origin_known CHECK (origin IN ('person', 'question', 'review')),
            ADD CONSTRAINT strategy_plan_versions_days_in_order CHECK (ends_on > starts_on),
            ADD CONSTRAINT strategy_plan_versions_handed_in_whole CHECK (state NOT IN ('waiting', 'in_force', 'replaced', 'refused') OR (digest IS NOT NULL AND submitted_at IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX strategy_plan_versions_one_in_force ON strategy_plan_versions (strategy_plan_id) WHERE state = 'in_force'");
        DB::statement("CREATE UNIQUE INDEX strategy_plan_versions_one_waits ON strategy_plan_versions (strategy_plan_id) WHERE state = 'waiting'");
        Schema::table('strategy_plans', static function (Blueprint $table): void {
            $table->foreign(['in_force_version_id', 'id'])->references(['id', 'strategy_plan_id'])->on('strategy_plan_versions')->restrictOnDelete();
        });

        $part = static function (Blueprint $table, string $name): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('strategy_plan_version_id');
            $table->string('key', 40);
            $table->string('name', 300);
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('person_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['strategy_plan_version_id', 'key']);
            $table->index('legal_entity_id');
            $table->index('person_id');
            $table->foreign(['strategy_plan_version_id', 'legal_entity_id'], $name.'_version_foreign')->references(['id', 'legal_entity_id'])->on('strategy_plan_versions')->restrictOnDelete();
        };

        Schema::create('strategy_objectives', static function (Blueprint $table) use ($part): void {
            $part($table, 'strategy_objectives');
            $table->string('theme_key', 40)->nullable();
            $table->text('why')->nullable();
            $table->date('due_on')->nullable();
        });

        Schema::create('strategy_key_results', static function (Blueprint $table) use ($part): void {
            $part($table, 'strategy_key_results');
            $table->string('objective_key', 40);
            $table->string('measure', 16);
            $table->string('metric', 80)->nullable();
            // Over how long it is read: a month, a quarter, twelve months, or as it stands on a day.
            $table->string('over', 16);
            $table->string('better', 8);
            $table->string('unit', 40)->nullable();
            $table->char('currency', 3)->nullable();
            // The figure as the engine gave it, or what a person wrote down, with the day it was so.
            $table->jsonb('baseline')->nullable();
            $table->date('baseline_on')->nullable();
            $table->unsignedBigInteger('strategy_evidence_id')->nullable();
            $table->decimal('target', 24, 6);
            $table->date('target_on');
            $table->text('note')->nullable();
            $table->index('strategy_evidence_id');
            $table->foreign(['strategy_evidence_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_evidence')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_key_results
            ADD CONSTRAINT strategy_key_results_measure_known CHECK ((measure = 'metric' AND metric IS NOT NULL) OR (measure = 'counted' AND metric IS NULL AND unit IS NOT NULL)),
            ADD CONSTRAINT strategy_key_results_over_known CHECK (over IN ('day', 'month', 'quarter', 'twelve_months')),
            ADD CONSTRAINT strategy_key_results_better_known CHECK (better IN ('up', 'down'))");

        Schema::create('strategy_initiatives', static function (Blueprint $table) use ($part): void {
            $part($table, 'strategy_initiatives');
            $table->string('theme_key', 40)->nullable();
            $table->jsonb('objective_keys')->default('[]');
            $table->text('what')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->char('country', 2)->nullable();
            $table->decimal('budget_amount', 24, 6)->nullable();
            $table->char('budget_currency', 3)->nullable();
            $table->string('budget_basis', 16)->nullable();
            $table->string('budget_source', 300)->nullable();
            // A budget of the product this one is spent out of. It is measured there and nowhere else.
            $table->foreignId('budget_id')->nullable()->constrained('budgets')->nullOnDelete();
            $table->jsonb('means')->default('[]');
            $table->jsonb('milestones')->default('[]');
            $table->jsonb('waits_for')->default('[]');
            $table->jsonb('project')->nullable();
            $table->jsonb('figures')->nullable();
            $table->string('engine_version', 16)->nullable();
            $table->index('budget_id');
        });
        DB::statement("ALTER TABLE strategy_initiatives
            ADD CONSTRAINT strategy_initiatives_days_in_order CHECK (due_on >= starts_on),
            ADD CONSTRAINT strategy_initiatives_budget_whole CHECK (num_nonnulls(budget_amount, budget_currency, budget_basis) IN (0, 3)),
            ADD CONSTRAINT strategy_initiatives_budget_basis_known CHECK (budget_basis IN ('verified', 'quoted', 'observed', 'assumed')),
            ADD CONSTRAINT strategy_initiatives_budget_not_less CHECK (budget_amount >= 0)");

        // Approved is approved: what was handed in changes only in what became of it.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_strategy_plan_version_stays() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE what_became text[] := ARRAY['state', 'approval_id', 'decided_by', 'decided_at', 'submitted_at', 'submitted_by', 'updated_at', 'digest', 'analyses', 'law_marks'];
            BEGIN
                IF OLD.state <> 'draft' AND (to_jsonb(NEW) - what_became) IS DISTINCT FROM (to_jsonb(OLD) - what_became) THEN
                    RAISE EXCEPTION 'A version of a plan that was handed in is not changed.' USING ERRCODE = 'restrict_violation';
                END IF;
                IF OLD.state IN ('in_force', 'replaced', 'refused') AND (NEW.digest IS DISTINCT FROM OLD.digest OR NEW.analyses IS DISTINCT FROM OLD.analyses OR NEW.law_marks IS DISTINCT FROM OLD.law_marks OR NEW.state = 'draft') THEN
                    RAISE EXCEPTION 'A version of a plan that was decided on is not changed.' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER strategy_plan_versions_stay BEFORE UPDATE ON strategy_plan_versions FOR EACH ROW EXECUTE FUNCTION premier_strategy_plan_version_stays();

            CREATE OR REPLACE FUNCTION premier_strategy_plan_part_stays() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE its bigint := CASE WHEN TG_OP = 'DELETE' THEN OLD.strategy_plan_version_id ELSE NEW.strategy_plan_version_id END;
            BEGIN
                -- A budget that was deleted leaves the initiative that named it.
                IF TG_OP = 'UPDATE' AND TG_TABLE_NAME = 'strategy_initiatives' AND (to_jsonb(NEW) - 'budget_id') = (to_jsonb(OLD) - 'budget_id') AND to_jsonb(NEW) -> 'budget_id' = 'null'::jsonb THEN
                    RETURN NEW;
                END IF;
                IF EXISTS (SELECT 1 FROM strategy_plan_versions WHERE id = its AND state <> 'draft') THEN
                    RAISE EXCEPTION 'A version of a plan that was handed in is not changed.' USING ERRCODE = 'restrict_violation';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END $$;
            SQL);
        foreach (['strategy_objectives', 'strategy_key_results', 'strategy_initiatives'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_stay BEFORE INSERT OR UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION premier_strategy_plan_part_stays();");
        }
    }

    public function down(): void
    {
        Schema::table('strategy_plans', static fn (Blueprint $table) => $table->dropForeign(['in_force_version_id', 'id']));
        foreach (['strategy_initiatives', 'strategy_key_results', 'strategy_objectives', 'strategy_plan_versions', 'strategy_plans'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::unprepared('DROP FUNCTION IF EXISTS premier_strategy_plan_part_stays(); DROP FUNCTION IF EXISTS premier_strategy_plan_version_stays();');
    }
};
