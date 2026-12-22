<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Workflows\WorkflowVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Workflows a business defines for itself, and each time one is carried out.
 *
 * The definition and the run are apart. A run copies the steps it started with, so changing a
 * workflow in March does not rewrite what February's run was asked to do. Two things are held here
 * rather than in a service: a step that needs a document is not done without one, and a step that
 * needs approval is not done until somebody other than the person who carried it out has given it.
 *
 * A recurring workflow opens one run per period. The period is a unique key, so two workers that
 * wake at the same moment open one run between them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_workflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('module_key', 48);
            $table->string('title', 255);
            $table->string('title_ar', 255)->nullable();
            $table->text('purpose')->nullable();
            $table->string('recurrence', 16)->nullable();
            $table->date('starts_on')->nullable();
            $table->string('status', 16)->default(WorkflowVocabulary::ACTIVE);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_workflows_id_entity_unique');
            $table->index(['legal_entity_id', 'module_key', 'status'], 'compliance_workflows_by_module');
        });

        $this->check('compliance_workflows', 'compliance_workflows_status_known',
            'status IN ('.self::quoted(WorkflowVocabulary::WORKFLOW_STATUSES).')');
        $this->check('compliance_workflows', 'compliance_workflows_recurrence_known',
            'recurrence IS NULL OR recurrence IN ('.self::quoted(WorkflowVocabulary::RECURRENCES).')');
        $this->check('compliance_workflows', 'compliance_workflows_recurrence_has_a_start',
            'recurrence IS NULL OR starts_on IS NOT NULL');
        $this->check('compliance_workflows', 'compliance_workflows_is_titled',
            "btrim(title) <> '' AND (title_ar IS NULL OR btrim(title_ar) <> '')");

        Schema::create('compliance_workflow_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_workflow_id');
            $this->stepColumns($table);
            $table->unsignedSmallInteger('due_offset_days')->default(0);
            $table->timestamps();

            $table->unique(['compliance_workflow_id', 'position'], 'compliance_workflow_steps_in_order');
        });

        $this->composite('compliance_workflow_steps', 'workflow', 'compliance_workflow_id', 'compliance_workflows', 'CASCADE');
        $this->stepChecks('compliance_workflow_steps');

        Schema::create('compliance_workflow_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_workflow_id');
            // The period a recurring workflow opened this for. Null on one a person started.
            $table->string('slot', 16)->nullable();
            $table->date('started_on');
            $table->string('state', 16)->default(WorkflowVocabulary::RUNNING);
            $table->unsignedBigInteger('compliance_record_id')->nullable();
            $table->unsignedBigInteger('compliance_requirement_id')->nullable();
            $table->unsignedBigInteger('legal_obligation_id')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->text('stopped_because')->nullable();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_workflow_runs_id_entity_unique');
            $table->index(['legal_entity_id', 'state'], 'compliance_workflow_runs_by_state');
        });

        DB::statement('CREATE UNIQUE INDEX compliance_workflow_runs_one_per_period ON compliance_workflow_runs '
            .'(compliance_workflow_id, slot) WHERE slot IS NOT NULL');
        $this->composite('compliance_workflow_runs', 'workflow', 'compliance_workflow_id', 'compliance_workflows', 'CASCADE');
        $this->composite('compliance_workflow_runs', 'record', 'compliance_record_id', 'compliance_records');
        $this->composite('compliance_workflow_runs', 'requirement', 'compliance_requirement_id', 'compliance_requirements');
        $this->composite('compliance_workflow_runs', 'obligation', 'legal_obligation_id', 'legal_obligations');
        $this->check('compliance_workflow_runs', 'compliance_workflow_runs_state_known',
            'state IN ('.self::quoted(WorkflowVocabulary::RUN_STATES).')');
        $this->check('compliance_workflow_runs', 'compliance_workflow_runs_ended_is_dated',
            "(state = 'running') = (ended_at IS NULL)");
        $this->check('compliance_workflow_runs', 'compliance_workflow_runs_stopped_says_why',
            "(state = 'stopped') = (stopped_because IS NOT NULL AND btrim(stopped_because) <> '')");

        Schema::create('compliance_workflow_run_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_workflow_run_id');
            $this->stepColumns($table);
            $table->date('due_on');
            $table->string('state', 24)->default(WorkflowVocabulary::WAITING);
            $table->text('note')->nullable();
            $table->foreignId('carried_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('carried_out_at')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->timestampTz('done_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_workflow_run_steps_id_entity_unique');
            $table->unique(['compliance_workflow_run_id', 'position'], 'compliance_workflow_run_steps_in_order');
            $table->index(['legal_entity_id', 'state', 'due_on'], 'compliance_workflow_run_steps_by_due');
        });

        $this->composite('compliance_workflow_run_steps', 'run', 'compliance_workflow_run_id', 'compliance_workflow_runs', 'CASCADE');
        $this->stepChecks('compliance_workflow_run_steps');
        $this->check('compliance_workflow_run_steps', 'compliance_workflow_run_steps_state_known',
            'state IN ('.self::quoted(WorkflowVocabulary::STEP_STATES).')');
        $this->check('compliance_workflow_run_steps', 'compliance_workflow_run_steps_done_is_dated',
            "(state = 'done') = (done_at IS NOT NULL)");
        $this->check('compliance_workflow_run_steps', 'compliance_workflow_run_steps_carried_out_is_dated',
            "state NOT IN ('awaiting_approval', 'done') OR carried_out_at IS NOT NULL");

        // A document can now be the evidence for a step.
        Schema::table('compliance_evidence', function (Blueprint $table): void {
            $table->unsignedBigInteger('compliance_workflow_run_step_id')->nullable()->after('compliance_assessment_id');
            $table->index('compliance_workflow_run_step_id', 'compliance_evidence_by_step');
        });

        $this->composite('compliance_evidence', 'step', 'compliance_workflow_run_step_id', 'compliance_workflow_run_steps', 'CASCADE');
        DB::statement('ALTER TABLE compliance_evidence DROP CONSTRAINT compliance_evidence_supports_one_thing');
        $this->check('compliance_evidence', 'compliance_evidence_supports_one_thing',
            'num_nonnulls(compliance_record_id, compliance_requirement_id, compliance_assessment_id, compliance_workflow_run_step_id) = 1');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_workflow_step_may_be_done() RETURNS trigger AS $$
            DECLARE
                granted record;
            BEGIN
                IF NEW.needs_evidence AND NOT EXISTS (
                    SELECT 1 FROM compliance_evidence WHERE compliance_workflow_run_step_id = NEW.id
                ) THEN
                    RAISE EXCEPTION 'workflow step % needs a document before it can be done', NEW.id
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.needs_approval THEN
                    SELECT status, decided_by INTO granted FROM approvals WHERE id = NEW.approval_id;

                    IF granted.status IS DISTINCT FROM 'approved' OR granted.decided_by IS NOT DISTINCT FROM NEW.carried_out_by THEN
                        RAISE EXCEPTION 'workflow step % needs the approval of somebody other than whoever carried it out', NEW.id
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER compliance_workflow_run_steps_are_done_properly
                BEFORE INSERT OR UPDATE OF state ON compliance_workflow_run_steps
                FOR EACH ROW WHEN (NEW.state = 'done')
                EXECUTE FUNCTION premier_workflow_step_may_be_done();
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE compliance_evidence DROP CONSTRAINT compliance_evidence_supports_one_thing');
        DB::table('compliance_evidence')->whereNotNull('compliance_workflow_run_step_id')->delete();
        Schema::table('compliance_evidence', function (Blueprint $table): void {
            $table->dropColumn('compliance_workflow_run_step_id');
        });
        $this->check('compliance_evidence', 'compliance_evidence_supports_one_thing',
            'num_nonnulls(compliance_record_id, compliance_requirement_id, compliance_assessment_id) = 1');

        Schema::dropIfExists('compliance_workflow_run_steps');
        Schema::dropIfExists('compliance_workflow_runs');
        Schema::dropIfExists('compliance_workflow_steps');
        Schema::dropIfExists('compliance_workflows');
        DB::statement('DROP FUNCTION IF EXISTS premier_workflow_step_may_be_done()');
    }

    private function stepColumns(Blueprint $table): void
    {
        $table->unsignedSmallInteger('position');
        $table->string('title', 255);
        $table->string('title_ar', 255)->nullable();
        $table->text('detail')->nullable();
        $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->boolean('needs_evidence')->default(false);
        $table->string('evidence_wanted', 255)->nullable();
        $table->boolean('needs_approval')->default(false);
    }

    private function stepChecks(string $table): void
    {
        $this->check($table, $table.'_is_titled', "btrim(title) <> '' AND (title_ar IS NULL OR btrim(title_ar) <> '')");
        $this->check($table, $table.'_position_from_one', 'position >= 1');
        $this->check($table, $table.'_says_which_evidence',
            "needs_evidence = (evidence_wanted IS NOT NULL AND btrim(evidence_wanted) <> '')");
    }

    private function composite(string $table, string $name, string $column, string $parent, ?string $onDelete = null): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %1$s_%2$s_foreign FOREIGN KEY (%3$s, legal_entity_id) REFERENCES %4$s (id, legal_entity_id)%5$s',
            $table, $name, $column, $parent, $onDelete === null ? '' : ' ON DELETE '.$onDelete,
        ));
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)', $table, $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression)));
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));
    }
};
