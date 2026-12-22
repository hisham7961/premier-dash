<?php

declare(strict_types=1);

use App\Models\LegalEntityChange;
use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Forming a company and closing one, as steps that are each finished by a proof.
 *
 * Who does a step and by when is a task on the shared board, so it is on that person's list with
 * everything else they do. The step keeps only how it ended and what shows it.
 *
 * Opening a bank account is a record of its own. It can be asked for more than once and refused, and
 * none of that is an account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_lifecycle_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 16);
            $table->date('opened_on');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->date('closed_on')->nullable();
            $table->string('closed_as', 16)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_note')->nullable();
            $table->timestamps();

            // For the step below: a step belongs to the same company as its case.
            $table->unique(['id', 'legal_entity_id'], 'legal_lifecycle_cases_id_entity_unique');
        });

        DB::statement('CREATE UNIQUE INDEX legal_lifecycle_cases_one_open ON legal_lifecycle_cases (legal_entity_id, kind) WHERE closed_on IS NULL');
        $this->check('legal_lifecycle_cases', 'kind_known', "kind IN ('incorporation', 'dissolution')");
        $this->check('legal_lifecycle_cases', 'end_is_whole', "(closed_on IS NULL) = (closed_as IS NULL) AND (closed_as IS NULL OR closed_as IN ('finished', 'given_up'))");
        $this->check('legal_lifecycle_cases', 'end_follows_its_start', 'closed_on IS NULL OR closed_on >= opened_on');
        $this->check('legal_lifecycle_cases', 'giving_up_says_why', "closed_as IS DISTINCT FROM 'given_up' OR btrim(COALESCE(closing_note, '')) <> ''");

        Schema::create('legal_bank_openings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('bank_name', 160);
            $table->char('currency', 3)->nullable();
            $table->text('purpose')->nullable();
            $table->string('status', 16)->default('requested');
            $table->date('requested_on');
            $table->date('review_started_on')->nullable();
            $table->date('decided_on')->nullable();
            $table->text('decision_reason')->nullable();
            $table->jsonb('checklist')->default('[]');
            $table->unsignedBigInteger('legal_entity_fact_id')->nullable();
            $table->unsignedBigInteger('caused_by_act_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'legal_bank_openings_id_entity_unique');
            $table->index(['legal_entity_id', 'status']);
        });

        // The account belongs to the company that asked for it, and the key says so.
        DB::statement('ALTER TABLE legal_entity_facts ADD CONSTRAINT legal_entity_facts_id_entity_unique UNIQUE (id, legal_entity_id)');
        DB::statement('ALTER TABLE legal_bank_openings ADD CONSTRAINT legal_bank_openings_fact_foreign FOREIGN KEY (legal_entity_fact_id, legal_entity_id) REFERENCES legal_entity_facts (id, legal_entity_id) ON DELETE RESTRICT');
        // The column in brackets is what is cleared. Without it the whole key would be, and the row
        // would lose the company it belongs to.
        DB::statement('ALTER TABLE legal_bank_openings ADD CONSTRAINT legal_bank_openings_cause_foreign FOREIGN KEY (caused_by_act_id, legal_entity_id) REFERENCES legal_governance_acts (id, legal_entity_id) ON DELETE SET NULL (caused_by_act_id)');
        $this->check('legal_bank_openings', 'status_known', "status IN ('requested', 'in_review', 'opened', 'refused', 'withdrawn')");
        $this->check('legal_bank_openings', 'an_account_is_named_once_open', "(status = 'opened') = (legal_entity_fact_id IS NOT NULL)");
        $this->check('legal_bank_openings', 'an_answer_is_dated', "(status IN ('opened', 'refused', 'withdrawn')) = (decided_on IS NOT NULL)");
        $this->check('legal_bank_openings', 'a_refusal_says_why', "status NOT IN ('refused', 'withdrawn') OR btrim(COALESCE(decision_reason, '')) <> ''");
        $this->check('legal_bank_openings', 'a_review_is_dated', "status <> 'in_review' OR review_started_on IS NOT NULL");
        $this->check('legal_bank_openings', 'dates_in_order', 'review_started_on IS NULL OR review_started_on >= requested_on');
        $this->check('legal_bank_openings', 'answer_follows', 'decided_on IS NULL OR decided_on >= COALESCE(review_started_on, requested_on)');
        $this->check('legal_bank_openings', 'checklist_is_a_list', "jsonb_typeof(checklist) = 'array'");
        $this->check('legal_bank_openings', 'bank_is_named', "btrim(bank_name) <> ''");

        Schema::create('legal_lifecycle_stages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('legal_lifecycle_case_id');
            $table->string('stage', 32);
            $table->smallInteger('position');
            // The registration this step ends, or the one it obtained.
            $table->unsignedBigInteger('legal_entity_registration_id')->nullable();
            $table->string('outcome', 16)->nullable();
            $table->date('settled_on')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('evidence_document_id')->nullable();
            $table->unsignedBigInteger('legal_governance_act_id')->nullable();
            $table->unsignedBigInteger('legal_bank_opening_id')->nullable();
            $table->timestamps();

            $table->index(['legal_lifecycle_case_id', 'position']);
        });

        foreach ([
            'case' => ['legal_lifecycle_case_id', 'legal_lifecycle_cases', 'RESTRICT'],
            'registration' => ['legal_entity_registration_id', 'legal_entity_registrations', 'RESTRICT'],
            'evidence' => ['evidence_document_id', 'legal_documents', 'SET NULL (evidence_document_id)'],
            'act' => ['legal_governance_act_id', 'legal_governance_acts', 'SET NULL (legal_governance_act_id)'],
            'bank' => ['legal_bank_opening_id', 'legal_bank_openings', 'SET NULL (legal_bank_opening_id)'],
        ] as $name => [$column, $table, $onDelete]) {
            DB::statement("ALTER TABLE legal_lifecycle_stages ADD CONSTRAINT legal_lifecycle_stages_{$name}_foreign FOREIGN KEY ({$column}, legal_entity_id) REFERENCES {$table} (id, legal_entity_id) ON DELETE {$onDelete}");
        }

        // One step for each registration there is to end, and one of every other kind.
        DB::statement("CREATE UNIQUE INDEX legal_lifecycle_stages_once ON legal_lifecycle_stages (legal_lifecycle_case_id, stage, COALESCE(CASE WHEN stage = 'deregistration' THEN legal_entity_registration_id END, 0))");
        $this->check('legal_lifecycle_stages', 'outcome_known', "outcome IS NULL OR outcome IN ('done', 'not_needed', 'refused')");
        $this->check('legal_lifecycle_stages', 'outcome_is_dated', '(outcome IS NULL) = (settled_on IS NULL)');
        $this->check('legal_lifecycle_stages', 'leaving_out_says_why', "outcome IS NULL OR outcome = 'done' OR btrim(COALESCE(note, '')) <> ''");
        $this->check('legal_lifecycle_stages', 'names_what_it_ends', "stage <> 'deregistration' OR legal_entity_registration_id IS NOT NULL");

        $this->vocabularies(Task::KINDS, LegalEntityChange::SUBJECTS, LegalEntityChange::WITH_VALUES);

        /*
         * A company is not dissolved while an authority still has it on a register, unless somebody
         * said why that one is left standing. Checked here too, because an import or a repair does
         * not pass through the application.
         */
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_entity_dissolution_ends_its_registrations() RETURNS trigger AS $$
            DECLARE
                open_kind text;
            BEGIN
                SELECT r.kind INTO open_kind
                FROM legal_entity_registrations r
                WHERE r.legal_entity_id = NEW.id
                  AND r.status IN ('active', 'suspended')
                  AND NOT EXISTS (
                      SELECT 1
                      FROM legal_lifecycle_stages s
                      JOIN legal_lifecycle_cases c ON c.id = s.legal_lifecycle_case_id
                      WHERE s.legal_entity_registration_id = r.id
                        AND s.stage = 'deregistration'
                        AND s.outcome = 'not_needed'
                        AND c.closed_as IS DISTINCT FROM 'given_up'
                  )
                LIMIT 1;

                IF open_kind IS NOT NULL THEN
                    RAISE EXCEPTION 'legal entity % still has an open % registration', NEW.id, open_kind
                        USING ERRCODE = 'check_violation', CONSTRAINT = 'legal_entities_dissolution_ends_its_registrations';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_entities_dissolution_ends_its_registrations
                BEFORE UPDATE ON legal_entities
                FOR EACH ROW
                WHEN (NEW.status = 'dissolved' AND OLD.status IS DISTINCT FROM 'dissolved')
                EXECUTE FUNCTION premier_entity_dissolution_ends_its_registrations();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS legal_entities_dissolution_ends_its_registrations ON legal_entities');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_entity_dissolution_ends_its_registrations()');

        // The rows that say these words have to go before the words do.
        DB::table('tasks')->where('kind', 'lifecycle_stage')->delete();
        DB::unprepared('ALTER TABLE legal_entity_changes DISABLE TRIGGER legal_entity_changes_are_kept');
        DB::table('legal_entity_changes')->whereIn('subject', ['lifecycle_stage', 'bank_opening'])->delete();
        DB::unprepared('ALTER TABLE legal_entity_changes ENABLE TRIGGER legal_entity_changes_are_kept');

        $this->vocabularies(
            array_values(array_diff(Task::KINDS, ['lifecycle_stage'])),
            array_values(array_diff(LegalEntityChange::SUBJECTS, ['lifecycle_stage', 'bank_opening'])),
            array_values(array_diff(LegalEntityChange::WITH_VALUES, ['lifecycle_stage', 'bank_opening'])),
        );

        Schema::dropIfExists('legal_lifecycle_stages');
        Schema::dropIfExists('legal_bank_openings');
        Schema::dropIfExists('legal_lifecycle_cases');
        DB::statement('ALTER TABLE legal_entity_facts DROP CONSTRAINT IF EXISTS legal_entity_facts_id_entity_unique');
    }

    /**
     * @param  list<string>  $kinds
     * @param  list<string>  $subjects
     * @param  list<string>  $withValues
     */
    private function vocabularies(array $kinds, array $subjects, array $withValues): void
    {
        $in = static fn (array $words): string => implode(', ', array_map(static fn (string $word): string => "'".$word."'", $words));

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT IF EXISTS tasks_kind_known');
        DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN ('.$in($kinds).'))');
        DB::statement('ALTER TABLE legal_entity_changes DROP CONSTRAINT IF EXISTS legal_entity_changes_subject_known');
        DB::statement('ALTER TABLE legal_entity_changes ADD CONSTRAINT legal_entity_changes_subject_known CHECK (subject IN ('.$in($subjects).'))');
        DB::statement('ALTER TABLE legal_entity_changes DROP CONSTRAINT IF EXISTS legal_entity_changes_facts_are_not_copied');
        DB::statement('ALTER TABLE legal_entity_changes ADD CONSTRAINT legal_entity_changes_facts_are_not_copied CHECK (subject IN ('.$in($withValues).') OR (before IS NULL AND after IS NULL))');
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$name} CHECK ({$rule})");
    }
};
