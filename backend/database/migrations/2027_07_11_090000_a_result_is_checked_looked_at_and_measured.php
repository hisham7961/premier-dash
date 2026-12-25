<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What was checked before and after a piece of work, who looked at it and what they said, and what is counted of it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_quality_rules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->jsonb('body');
            $table->text('why');
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['office_id', 'number']);
        });

        Schema::create('workforce_checks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('deliverable_id')->nullable();
            // One going through the gate, with all its checks.
            $table->uuid('gate');
            // `before` the work, `after` it, or `again` when somebody looked at what was finished.
            $table->string('moment', 8);
            $table->string('key', 48);
            $table->string('state', 16);
            $table->string('severity', 10);
            $table->string('why', 80)->nullable();
            // Counts, days and codes. No figure of the books, no name and no sentence of the result.
            $table->jsonb('saw')->default('{}');
            $table->unsignedInteger('plan_version');
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('version_id')->nullable();
            $table->char('digest', 64)->nullable();
            $table->unsignedSmallInteger('list_version');
            $table->unsignedInteger('rule_number')->default(0);
            $table->timestampTz('created_at');

            $table->unique(['gate', 'key']);
            $table->index(['office_id', 'state', 'created_at']);
            $table->index(['deployment_id', 'key', 'created_at']);
            $table->index('deliverable_id');
            $table->index('order_id');
            $table->index('version_id');
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['deliverable_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deliverables')->restrictOnDelete();
            $table->foreign(['version_id', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_checks
            ADD CONSTRAINT workforce_checks_moment_known CHECK (moment IN ('before', 'after', 'again')),
            ADD CONSTRAINT workforce_checks_state_known CHECK (state IN ('passed', 'noted', 'failed', 'not_applicable')),
            ADD CONSTRAINT workforce_checks_severity_known CHECK (severity IN ('note', 'minor', 'material', 'critical')),
            ADD CONSTRAINT workforce_checks_says_why CHECK (state = 'passed' OR why IS NOT NULL),
            ADD CONSTRAINT workforce_checks_of_a_result CHECK ((moment = 'before') = (deliverable_id IS NULL))");

        Schema::create('workforce_reviews', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('deliverable_id');
            // The other of two results that contradict each other.
            $table->unsignedBigInteger('beside_id')->nullable();
            $table->string('kind', 12);
            $table->string('level', 10);
            $table->string('why', 48);
            $table->string('state', 10)->default('waiting');
            $table->foreignId('asked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('asked_by_deployment_id')->nullable();
            // Who is asked. Another who may do it can take it on.
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('reviewer_deployment_id')->nullable();
            // The person an employee that looks reports to: never whoever made what it looks at.
            $table->foreignId('answers_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->char('digest', 64);
            $table->unsignedInteger('plan_version');
            $table->unsignedBigInteger('worker_id')->nullable();
            $table->unsignedBigInteger('worker_version_id')->nullable();
            $table->unsignedBigInteger('reviewer_version_id')->nullable();
            $table->string('method', 32)->nullable();
            $table->string('verdict', 16)->nullable();
            $table->string('severity', 10)->nullable();
            // Each with its kind, severity, evidence and, where it became one, the piece of work on the board.
            $table->jsonb('findings')->default('[]');
            $table->text('said')->nullable();
            // As the person states it. Nobody here verifies it.
            $table->string('qualification', 300)->nullable();
            $table->boolean('asked_for_it')->default(false);
            $table->jsonb('set_aside')->default('[]');
            $table->text('set_aside_why')->nullable();
            $table->foreignId('set_aside_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('set_aside_at')->nullable();
            $table->timestampTz('given_at')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state', 'created_at']);
            $table->index(['reviewer_user_id', 'state']);
            $table->index(['reviewer_deployment_id', 'state']);
            $table->index(['worker_id', 'given_at']);
            foreach (['order_id', 'deliverable_id', 'beside_id', 'asked_by_user_id', 'asked_by_deployment_id', 'answers_to', 'worker_version_id', 'reviewer_version_id', 'set_aside_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['deliverable_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deliverables')->restrictOnDelete();
            $table->foreign(['beside_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deliverables')->restrictOnDelete();
            $table->foreign(['asked_by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['reviewer_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['worker_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['worker_version_id', 'worker_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
            $table->foreign(['reviewer_version_id', 'reviewer_deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_reviews
            ADD CONSTRAINT workforce_reviews_kind_known CHECK (kind IN ('due', 'sample', 'third_look', 'outcome')),
            ADD CONSTRAINT workforce_reviews_level_known CHECK (level IN ('reviewer', 'person', 'qualified')),
            ADD CONSTRAINT workforce_reviews_state_known CHECK (state IN ('waiting', 'given', 'withdrawn')),
            ADD CONSTRAINT workforce_reviews_verdict_known CHECK (verdict IN ('accepted', 'returned', 'refused', 'cannot_say', 'this_one_holds', 'the_other_holds', 'both_stand', 'came_true', 'partly', 'did_not')),
            ADD CONSTRAINT workforce_reviews_given_by_one CHECK (state <> 'given' OR (verdict IS NOT NULL AND given_at IS NOT NULL AND method IS NOT NULL AND num_nonnulls(reviewer_user_id, reviewer_deployment_id) = 1)),
            ADD CONSTRAINT workforce_reviews_asked_of_one CHECK (num_nonnulls(reviewer_user_id, reviewer_deployment_id) <= 1),
            ADD CONSTRAINT workforce_reviews_not_of_ones_own CHECK (reviewer_deployment_id IS NULL OR reviewer_deployment_id IS DISTINCT FROM worker_id),
            ADD CONSTRAINT workforce_reviews_an_employee_answers_to_somebody CHECK (reviewer_deployment_id IS NULL OR answers_to IS NOT NULL),
            ADD CONSTRAINT workforce_reviews_an_employee_is_not_qualified CHECK (reviewer_deployment_id IS NULL OR (level = 'reviewer' AND qualification IS NULL)),
            ADD CONSTRAINT workforce_reviews_two_results CHECK ((kind = 'third_look') = (beside_id IS NOT NULL) AND beside_id IS DISTINCT FROM deliverable_id),
            ADD CONSTRAINT workforce_reviews_put_aside_with_a_reason CHECK (set_aside = '[]'::jsonb OR (set_aside_why IS NOT NULL AND set_aside_by IS NOT NULL AND set_aside_at IS NOT NULL))");
        // One of a kind waits for one result, however often it was asked for.
        DB::statement("CREATE UNIQUE INDEX workforce_reviews_one_waits ON workforce_reviews (deliverable_id, kind, COALESCE(beside_id, 0)) WHERE state = 'waiting'");

        Schema::create('workforce_measures', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id');
            $table->unsignedBigInteger('version_id');
            $table->string('measure', 48);
            // The month it was counted over, by the calendar of the office.
            $table->date('from_on');
            $table->date('until_on');
            $table->string('state', 12);
            $table->string('why', 80)->nullable();
            $table->unsignedBigInteger('numerator')->nullable();
            $table->unsignedBigInteger('denominator')->nullable();
            // How many pieces of work it was counted on, and out of how many.
            $table->unsignedInteger('sample');
            $table->unsignedInteger('of_all');
            $table->unsignedInteger('least_sample');
            $table->string('target', 40)->nullable();
            $table->unsignedSmallInteger('method_version');
            $table->jsonb('extra')->default('{}');
            $table->timestampTz('created_at');

            $table->unique(['version_id', 'measure', 'from_on']);
            $table->index(['office_id', 'from_on']);
            $table->index(['deployment_id', 'measure', 'from_on']);
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['version_id', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_measures
            ADD CONSTRAINT workforce_measures_state_known CHECK (state IN ('verified', 'sampled', 'self', 'pending', 'unavailable')),
            ADD CONSTRAINT workforce_measures_days_in_order CHECK (until_on >= from_on),
            ADD CONSTRAINT workforce_measures_counted_or_says_why CHECK ((numerator IS NULL) = (denominator IS NULL) AND (state <> 'unavailable' OR why IS NOT NULL)),
            ADD CONSTRAINT workforce_measures_sample_within CHECK (sample <= of_all)");

        // What was checked and counted, and a rule that held, are never written over. A review is written until it is given.
        DB::unprepared("CREATE OR REPLACE FUNCTION premier_workforce_review_is_kept() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF TG_OP = 'DELETE' OR OLD.state <> 'waiting' OR (OLD.office_id, OLD.order_id, OLD.deliverable_id, OLD.digest, OLD.kind, OLD.needs, OLD.plan_version) IS DISTINCT FROM (NEW.office_id, NEW.order_id, NEW.deliverable_id, NEW.digest, NEW.kind, NEW.needs, NEW.plan_version) THEN
                    RAISE EXCEPTION 'A review of the workforce is kept as it was given';
                END IF;
                RETURN NEW;
            END \$\$;
            CREATE TRIGGER workforce_reviews_are_kept BEFORE UPDATE OR DELETE ON workforce_reviews FOR EACH ROW EXECUTE FUNCTION premier_workforce_review_is_kept();");

        foreach (['workforce_quality_rules', 'workforce_checks', 'workforce_measures'] as $kept) {
            DB::unprepared("CREATE TRIGGER {$kept}_are_kept BEFORE UPDATE OR DELETE ON {$kept} FOR EACH ROW EXECUTE FUNCTION premier_workforce_row_is_kept();");
        }
    }

    public function down(): void
    {
        foreach (['workforce_measures', 'workforce_reviews', 'workforce_checks', 'workforce_quality_rules'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS premier_workforce_review_is_kept()');
    }
};
