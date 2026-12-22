<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Requirements\RequirementVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a legal entity has to do, who asks for it, and what its status rests on.
 *
 * Four things a careless write would get wrong are refused by the database itself:
 *
 * - **Who asks.** A law names the approved rule version it comes from; a contract names the document
 *   that was signed; a platform's rule names the platform's own document and the day it was read; a
 *   policy names who approved it; guidance is marked as binding nobody. None of them can carry
 *   another's provenance, so a platform's terms can never be stored looking like a statute.
 * - **Met.** A requirement is met only while it points at an assessment that concluded so and that
 *   has evidence. Uploading a file changes nothing.
 * - **Does not apply.** Only where something decided that, and a derived answer cites its rule.
 * - **An assessment** is a record of what somebody concluded on a day. It is added to, never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('module_key', 48);
            // The app, service or data set it is about, where it is about one.
            $table->unsignedBigInteger('compliance_record_id')->nullable();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            // The verified activities it was found to belong to.
            $table->jsonb('activity_codes')->default('[]');

            $table->string('source_class', 16);
            $table->string('origin', 16)->default(RequirementVocabulary::ENTERED);
            $table->string('derived_key', 160)->nullable();

            $table->string('title', 255);
            $table->string('title_ar', 255)->nullable();
            $table->text('detail')->nullable();
            $table->text('detail_ar')->nullable();

            $table->string('applicability', 16)->default(RequirementVocabulary::UNDECIDED);
            $table->text('applicability_reason')->nullable();
            // Which inputs the rule could not read, by name. Never a value.
            $table->jsonb('applicability_gaps')->default('[]');

            $table->string('status', 16)->default(RequirementVocabulary::UNKNOWN);
            $table->text('status_reason')->nullable();
            $table->unsignedBigInteger('current_assessment_id')->nullable();

            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            // Set when a rule dated it; null when a person did.
            $table->foreignId('due_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->date('last_reviewed_on')->nullable();
            $table->date('next_review_on')->nullable();

            // A law.
            $table->foreignId('legal_rule_id')->nullable()->constrained('legal_rules')->restrictOnDelete();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->unsignedBigInteger('legal_obligation_id')->nullable();

            // A contract.
            $table->text('counterparty')->nullable();
            $table->unsignedBigInteger('agreement_document_id')->nullable();
            $table->unsignedInteger('agreement_document_version')->nullable();
            $table->string('clause', 128)->nullable();

            // A platform's rule.
            $table->string('platform', 16)->nullable();
            $table->string('document_reference', 512)->nullable();
            $table->string('document_title', 255)->nullable();
            $table->string('document_version', 64)->nullable();
            $table->date('document_dated_on')->nullable();
            $table->date('document_retrieved_on')->nullable();

            // Our own policy.
            $table->string('approved_by_name', 160)->nullable();
            $table->date('approved_on')->nullable();
            $table->unsignedBigInteger('policy_record_id')->nullable();

            // Guidance.
            $table->string('issuer', 160)->nullable();
            $table->boolean('is_binding')->default(true);

            // Set when the rule it came from stopped governing. The row stays as history.
            $table->timestampTz('retired_at')->nullable();
            $table->string('retired_because', 160)->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_requirements_id_entity_unique');
            $table->unique(['legal_entity_id', 'derived_key'], 'compliance_requirements_derived_once');
            $table->index(['legal_entity_id', 'module_key', 'status'], 'compliance_requirements_by_module');
            $table->index(['legal_entity_id', 'due_on'], 'compliance_requirements_by_due');
            $table->index(['legal_entity_id', 'source_class'], 'compliance_requirements_by_source');
            $table->index('legal_rule_version_id', 'compliance_requirements_by_rule_version');
        });

        $this->composite('compliance_requirements', 'record', 'compliance_record_id', 'compliance_records');
        $this->composite('compliance_requirements', 'policy', 'policy_record_id', 'compliance_records');
        $this->composite('compliance_requirements', 'agreement', 'agreement_document_id', 'legal_documents');
        $this->composite('compliance_requirements', 'obligation', 'legal_obligation_id', 'legal_obligations');

        foreach ([
            'source_class' => RequirementVocabulary::SOURCE_CLASSES,
            'origin' => RequirementVocabulary::ORIGINS,
            'applicability' => RequirementVocabulary::APPLICABILITY,
            'status' => RequirementVocabulary::STATUSES,
        ] as $column => $values) {
            $this->check('compliance_requirements', 'compliance_requirements_'.$column.'_known',
                $column.' IN ('.self::quoted($values).')');
        }

        $this->check('compliance_requirements', 'compliance_requirements_platform_known',
            'platform IS NULL OR platform IN ('.self::quoted(RequirementVocabulary::PLATFORMS).')');
        $this->check('compliance_requirements', 'compliance_requirements_is_titled',
            "btrim(title) <> '' AND (title_ar IS NULL OR btrim(title_ar) <> '')");

        // Each class carries its own provenance and nobody else's.
        $this->check('compliance_requirements', 'compliance_requirements_a_law_names_its_rule', "
            (source_class = 'statute') = (legal_rule_version_id IS NOT NULL)
            AND (source_class = 'statute') = (legal_rule_id IS NOT NULL)
            AND (source_class = 'statute' OR (legal_obligation_id IS NULL AND due_rule_version_id IS NULL AND origin = 'entered'))
            AND (source_class <> 'statute' OR jurisdiction_id IS NOT NULL)
        ");
        $this->check('compliance_requirements', 'compliance_requirements_a_contract_names_its_document', "
            (source_class = 'contract') = (agreement_document_id IS NOT NULL)
            AND (source_class = 'contract') = (counterparty IS NOT NULL)
            AND (agreement_document_id IS NULL) = (agreement_document_version IS NULL)
            AND (source_class = 'contract' OR clause IS NULL)
        ");
        $this->check('compliance_requirements', 'compliance_requirements_a_platform_rule_names_its_document', "
            (source_class = 'platform_rule') = (platform IS NOT NULL)
            AND (source_class = 'platform_rule') = (document_reference IS NOT NULL)
            AND (source_class = 'platform_rule') = (document_retrieved_on IS NOT NULL)
            AND (source_class <> 'platform_rule' OR document_version IS NOT NULL OR document_dated_on IS NOT NULL)
            AND (source_class = 'platform_rule' OR (document_title IS NULL AND document_version IS NULL AND document_dated_on IS NULL))
        ");
        $this->check('compliance_requirements', 'compliance_requirements_a_policy_names_its_approver', "
            (source_class = 'internal_policy') = (approved_by_name IS NOT NULL)
            AND (source_class = 'internal_policy') = (approved_on IS NOT NULL)
            AND (source_class = 'internal_policy' OR policy_record_id IS NULL)
        ");
        $this->check('compliance_requirements', 'compliance_requirements_guidance_binds_nobody', "
            (source_class = 'guidance') = (issuer IS NOT NULL)
            AND (source_class = 'guidance') = (is_binding IS FALSE)
        ");

        // Derived rows are keyed so a second evaluation refreshes them instead of doubling them.
        $this->check('compliance_requirements', 'compliance_requirements_derived_is_keyed',
            "(origin = 'derived') = (derived_key IS NOT NULL)");

        // The two "does not apply" columns are one claim.
        $this->check('compliance_requirements', 'compliance_requirements_not_applicable_agrees', "
            (status = 'not_applicable') = (applicability = 'does_not_apply')
            AND (applicability <> 'does_not_apply' OR (applicability_reason IS NOT NULL AND btrim(applicability_reason) <> ''))
        ");
        $this->check('compliance_requirements', 'compliance_requirements_undecided_is_never_met',
            "applicability <> 'undecided' OR status NOT IN ('met', 'not_met')");
        $this->check('compliance_requirements', 'compliance_requirements_blocked_says_by_what',
            "status <> 'blocked' OR (status_reason IS NOT NULL AND btrim(status_reason) <> '')");
        $this->check('compliance_requirements', 'compliance_requirements_conclusion_rests_on_an_assessment',
            "status NOT IN ('met', 'not_met') OR current_assessment_id IS NOT NULL");
        $this->check('compliance_requirements', 'compliance_requirements_retired_says_why',
            '(retired_at IS NULL) = (retired_because IS NULL)');

        Schema::create('compliance_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_requirement_id');
            $table->string('outcome', 16);
            $table->date('assessed_on');
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            // Kept beside the account, so the assessment still names somebody once the account is gone.
            $table->string('assessed_by_name', 160);
            // The version of the policy it was assessed against, where there is one.
            $table->unsignedBigInteger('policy_record_id')->nullable();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->text('note');
            $table->timestampTz('recorded_at');
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'compliance_assessments_id_entity_unique');
            $table->index(['compliance_requirement_id', 'assessed_on'], 'compliance_assessments_by_requirement');
        });

        $this->composite('compliance_assessments', 'requirement', 'compliance_requirement_id', 'compliance_requirements', 'CASCADE');
        $this->composite('compliance_assessments', 'policy', 'policy_record_id', 'compliance_records');
        $this->check('compliance_assessments', 'compliance_assessments_outcome_known',
            'outcome IN ('.self::quoted(RequirementVocabulary::OUTCOMES).')');
        $this->check('compliance_assessments', 'compliance_assessments_says_what_was_found',
            "btrim(note) <> '' AND btrim(assessed_by_name) <> ''");

        $this->composite('compliance_requirements', 'assessment', 'current_assessment_id', 'compliance_assessments');

        Schema::create('compliance_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_record_id')->nullable();
            $table->unsignedBigInteger('compliance_requirement_id')->nullable();
            $table->unsignedBigInteger('compliance_assessment_id')->nullable();
            $table->unsignedBigInteger('legal_document_id');
            // What the document was when it was relied on: a later version is a different document.
            $table->unsignedInteger('document_version');
            $table->char('document_sha256', 64)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('linked_at');
            $table->timestamps();

            $table->index('compliance_record_id', 'compliance_evidence_by_record');
            $table->index('compliance_requirement_id', 'compliance_evidence_by_requirement');
            $table->index('compliance_assessment_id', 'compliance_evidence_by_assessment');
            $table->index('legal_document_id', 'compliance_evidence_by_document');
        });

        $this->composite('compliance_evidence', 'record', 'compliance_record_id', 'compliance_records', 'CASCADE');
        $this->composite('compliance_evidence', 'requirement', 'compliance_requirement_id', 'compliance_requirements', 'CASCADE');
        $this->composite('compliance_evidence', 'assessment', 'compliance_assessment_id', 'compliance_assessments', 'CASCADE');
        $this->composite('compliance_evidence', 'document', 'legal_document_id', 'legal_documents');
        $this->check('compliance_evidence', 'compliance_evidence_supports_one_thing',
            'num_nonnulls(compliance_record_id, compliance_requirement_id, compliance_assessment_id) = 1');
        $this->check('compliance_evidence', 'compliance_evidence_digest_is_hex',
            "document_sha256 IS NULL OR document_sha256 ~ '^[0-9a-f]{64}$'");

        // The controls the business says answer a requirement. No control linked is "not known".
        Schema::create('compliance_requirement_controls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('compliance_requirement_id');
            $table->unsignedBigInteger('compliance_control_id');
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['compliance_requirement_id', 'compliance_control_id'], 'compliance_requirement_controls_once');
            $table->index('compliance_control_id', 'compliance_requirement_controls_by_control');
        });

        $this->composite('compliance_requirement_controls', 'requirement', 'compliance_requirement_id', 'compliance_requirements', 'CASCADE');
        $this->composite('compliance_requirement_controls', 'control', 'compliance_control_id', 'compliance_controls', 'CASCADE');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_requirement_rests_on_its_assessment() RETURNS trigger AS $$
            DECLARE
                concluded varchar;
            BEGIN
                SELECT outcome INTO concluded FROM compliance_assessments
                WHERE id = NEW.current_assessment_id AND compliance_requirement_id = NEW.id;

                IF concluded IS DISTINCT FROM NEW.status THEN
                    RAISE EXCEPTION 'requirement % is marked % and its assessment does not say so', NEW.id, NEW.status
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.status = 'met' AND NOT EXISTS (
                    SELECT 1 FROM compliance_evidence WHERE compliance_assessment_id = NEW.current_assessment_id
                ) THEN
                    RAISE EXCEPTION 'requirement % is marked met and its assessment has no evidence', NEW.id
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER compliance_requirements_rest_on_an_assessment
                BEFORE INSERT OR UPDATE ON compliance_requirements
                FOR EACH ROW WHEN (NEW.status IN ('met', 'not_met'))
                EXECUTE FUNCTION premier_requirement_rests_on_its_assessment();

            CREATE OR REPLACE FUNCTION premier_assessment_is_history() RETURNS trigger AS $$
            BEGIN
                -- Deleting an account may clear the link to it; nothing else about an assessment moves.
                IF ROW(NEW.compliance_requirement_id, NEW.legal_entity_id, NEW.outcome, NEW.assessed_on,
                       NEW.assessed_by_name, NEW.policy_record_id, NEW.legal_rule_version_id, NEW.note)
                   IS DISTINCT FROM
                   ROW(OLD.compliance_requirement_id, OLD.legal_entity_id, OLD.outcome, OLD.assessed_on,
                       OLD.assessed_by_name, OLD.policy_record_id, OLD.legal_rule_version_id, OLD.note)
                   OR (NEW.assessed_by IS NOT NULL AND NEW.assessed_by IS DISTINCT FROM OLD.assessed_by) THEN
                    RAISE EXCEPTION 'assessment % is a record of what was concluded and cannot be edited', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER compliance_assessments_are_history
                BEFORE UPDATE ON compliance_assessments
                FOR EACH ROW EXECUTE FUNCTION premier_assessment_is_history();

            CREATE OR REPLACE FUNCTION premier_assessment_evidence_stays() RETURNS trigger AS $$
            BEGIN
                IF OLD.compliance_assessment_id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM compliance_requirements
                    WHERE current_assessment_id = OLD.compliance_assessment_id AND status = 'met'
                ) AND (SELECT count(*) FROM compliance_evidence
                       WHERE compliance_assessment_id = OLD.compliance_assessment_id) <= 1 THEN
                    RAISE EXCEPTION 'the last evidence behind a met requirement cannot be removed'
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            -- Direct deletes only: when the entity or the requirement goes, its evidence goes with it.
            CREATE TRIGGER compliance_evidence_behind_a_met_requirement_stays
                BEFORE DELETE ON compliance_evidence
                FOR EACH ROW WHEN (pg_trigger_depth() = 0)
                EXECUTE FUNCTION premier_assessment_evidence_stays();
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE compliance_requirements DROP CONSTRAINT IF EXISTS compliance_requirements_assessment_foreign');
        Schema::dropIfExists('compliance_requirement_controls');
        Schema::dropIfExists('compliance_evidence');
        Schema::dropIfExists('compliance_assessments');
        Schema::dropIfExists('compliance_requirements');
        DB::statement('DROP FUNCTION IF EXISTS premier_requirement_rests_on_its_assessment()');
        DB::statement('DROP FUNCTION IF EXISTS premier_assessment_is_history()');
        DB::statement('DROP FUNCTION IF EXISTS premier_assessment_evidence_stays()');
    }

    /** A child row and its parent belong to one legal entity, and the database says so. */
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
