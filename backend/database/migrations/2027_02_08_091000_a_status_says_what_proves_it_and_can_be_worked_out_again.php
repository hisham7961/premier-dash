<?php

declare(strict_types=1);

use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalObligationOverride;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a compliance status rests on, kept so that the same answer can be reached again.
 *
 * Until now a row of evidence was proof the moment somebody typed it. It is now a claim until a
 * person accepts it, it can expire, it remembers which version of the rule it was accepted against,
 * and once decided it is corrected by a new version rather than edited.
 *
 * Three tables beside it: every evaluation that changed an answer, every override of one, and every
 * time somebody was asked to step in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_obligation_evidence', function (Blueprint $table): void {
            $table->string('provenance', 16)->default(LegalObligationEvidence::ASSERTED);

            // Whether it shows the duty was met or that it was not. A penalty notice is evidence too.
            $table->string('shows', 16)->default(LegalObligationEvidence::FULFILMENT);

            $table->unsignedBigInteger('legal_document_id')->nullable();
            // The digest of the file as it was when this was recorded. A file swapped afterwards
            // no longer matches, and the evidence stops proving anything.
            $table->char('sha256', 64)->nullable();

            $table->date('valid_until')->nullable();

            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('replaces_id')->nullable()
                ->constrained('legal_obligation_evidence')->noActionOnDelete();

            $table->string('review_state', 16)->default(LegalObligationEvidence::AWAITING);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();

            // The rule version the duty rested on when this was accepted. Null for a duty recorded
            // by hand, which rests on its stated provenance instead.
            $table->foreignId('accepted_rule_version_id')->nullable()
                ->constrained('legal_rule_versions')->restrictOnDelete();

            $table->boolean('legal_hold')->default(false);
            $table->text('legal_hold_reason')->nullable();
            $table->foreignId('legal_hold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('legal_hold_at')->nullable();

            $table->index(['legal_obligation_id', 'review_state'], 'legal_obligation_evidence_review_index');
            $table->index('valid_until', 'legal_obligation_evidence_valid_until_index');
            $table->index('legal_document_id', 'legal_obligation_evidence_document_index');
            $table->index('replaces_id', 'legal_obligation_evidence_replaces_index');
            $table->index('accepted_rule_version_id', 'legal_obligation_evidence_rule_version_index');
            $table->index('approval_id', 'legal_obligation_evidence_approval_index');
        });

        // Both columns, so one entity's document can never be another's evidence. Only the document
        // is cleared when it goes: the evidence stays, and says its document is gone.
        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligation_evidence
            ADD CONSTRAINT legal_obligation_evidence_document_foreign
            FOREIGN KEY (legal_document_id, legal_entity_id)
            REFERENCES legal_documents (id, legal_entity_id)
            ON DELETE SET NULL (legal_document_id)
        SQL);

        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_provenance_known', $this->oneOf('provenance', LegalObligationEvidence::PROVENANCES));
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_shows_known', $this->oneOf('shows', LegalObligationEvidence::SHOWS));
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_review_known', $this->oneOf('review_state', LegalObligationEvidence::REVIEW_STATES));
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_decision_is_dated', <<<'SQL'
            review_state = 'awaiting' OR reviewed_at IS NOT NULL
        SQL);
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_refusal_says_why', <<<'SQL'
            review_state NOT IN ('rejected', 'withdrawn') OR (review_note IS NOT NULL AND btrim(review_note) <> '')
        SQL);
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_version_starts_at_one', 'version >= 1');
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_replaces_another', 'replaces_id IS NULL OR replaces_id <> id');
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_digest_is_one', <<<'SQL'
            sha256 IS NULL OR sha256 ~ '^[0-9a-f]{64}$'
        SQL);
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_hold_says_why', <<<'SQL'
            legal_hold IS FALSE OR (legal_hold_reason IS NOT NULL AND btrim(legal_hold_reason) <> '' AND legal_hold_at IS NOT NULL)
        SQL);

        Schema::table('legal_obligations', function (Blueprint $table): void {
            // What the evidence and the rules add up to on their own, kept beside the status a
            // reader sees. The two differ only while an approved override stands.
            $table->string('computed_status', 16)->nullable();
            $table->string('status_because', 64)->nullable();
            $table->timestampTz('status_since')->nullable();

            // Something that has not happened yet and may, such as a threshold the forecast says
            // will be crossed. It can put a duty at risk and can never show a breach.
            $table->string('indication', 48)->nullable();
            $table->date('indicated_for')->nullable();
        });

        $this->check('legal_obligations', 'legal_obligations_computed_status_known', 'computed_status IS NULL OR '.$this->oneOf('computed_status', LegalObligation::STATUSES));
        $this->check('legal_obligations', 'legal_obligations_indication_known', 'indication IS NULL OR '.$this->oneOf('indication', LegalObligation::INDICATIONS));

        Schema::table('legal_obligation_contributions', function (Blueprint $table): void {
            // Which dated facts the rule read, by id. Never what they said.
            $table->jsonb('facts_read')->default(DB::raw("'[]'::jsonb"));
            // What they said, encrypted and never served, so the answer can be worked out again
            // after the facts have moved on.
            $table->text('inputs_sealed')->nullable();
        });

        Schema::create('legal_obligation_overrides', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_obligation_id');
            $table->unsignedBigInteger('legal_entity_id');

            $table->string('overridden_from', 16);
            $table->string('status', 16);
            $table->text('override_reason');
            $table->foreignId('overridden_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('permission_held', 64);

            $table->string('state', 16)->default(LegalObligationOverride::AWAITING);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->date('until')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_because', 32)->nullable();
            $table->timestamps();

            $table->index(['legal_obligation_id', 'state'], 'legal_obligation_overrides_state_index');
            $table->index('legal_entity_id');
            $table->index('approval_id');
        });

        $this->belongsToItsObligation('legal_obligation_overrides');
        $this->check('legal_obligation_overrides', 'legal_obligation_overrides_from_known', $this->oneOf('overridden_from', LegalObligation::STATUSES));
        // Compliant needs evidence and not applicable needs a rule that says so. Neither can be
        // reached by somebody asserting it.
        $this->check('legal_obligation_overrides', 'legal_obligation_overrides_never_a_clean_bill', $this->oneOf('status', LegalObligationOverride::REACHABLE));
        $this->check('legal_obligation_overrides', 'legal_obligation_overrides_state_known', $this->oneOf('state', LegalObligationOverride::STATES));
        $this->check('legal_obligation_overrides', 'legal_obligation_overrides_says_why', "btrim(override_reason) <> ''");
        $this->check('legal_obligation_overrides', 'legal_obligation_overrides_changes_something', 'status <> overridden_from');
        $this->check('legal_obligation_overrides', 'legal_obligation_overrides_standing_was_approved', <<<'SQL'
            state <> 'in_force' OR (approval_id IS NOT NULL AND decided_at IS NOT NULL)
        SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legal_obligation_overrides_one_live
            ON legal_obligation_overrides (legal_obligation_id)
            WHERE state IN ('awaiting', 'in_force')
        SQL);

        Schema::create('legal_obligation_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_obligation_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedInteger('sequence');

            $table->timestampTz('evaluated_at');
            // The day it was judged for, on the entity's own calendar.
            $table->date('judged_on');
            $table->string('cause', 24);
            $table->foreignId('caused_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('applicability', 8);
            $table->string('computed_status', 16);
            $table->string('compliance_status', 16);
            $table->string('status_because', 64);
            $table->string('period_key', 32);
            $table->date('due_on')->nullable();
            $table->foreignId('rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();

            $table->jsonb('basis');
            $table->text('inputs_sealed')->nullable();
            $table->char('basis_digest', 64);
            $table->timestamp('created_at')->nullable();

            $table->unique(['legal_obligation_id', 'sequence'], 'legal_obligation_evaluations_sequence_unique');
            $table->index(['legal_entity_id', 'evaluated_at'], 'legal_obligation_evaluations_entity_index');
            $table->index('rule_version_id');
        });

        $this->belongsToItsObligation('legal_obligation_evaluations');
        $this->check('legal_obligation_evaluations', 'legal_obligation_evaluations_cause_known', $this->oneOf('cause', LegalObligationEvaluation::CAUSES));
        $this->check('legal_obligation_evaluations', 'legal_obligation_evaluations_status_known', $this->oneOf('compliance_status', LegalObligation::STATUSES));
        $this->check('legal_obligation_evaluations', 'legal_obligation_evaluations_computed_known', $this->oneOf('computed_status', LegalObligation::STATUSES));

        Schema::create('legal_obligation_escalations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_obligation_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->timestampTz('raised_at');
            // Null when nobody answered a notice and the platform raised it itself.
            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('raised_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->timestampTz('answered_at')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_obligation_id', 'raised_at'], 'legal_obligation_escalations_index');
            $table->index('legal_entity_id');
        });

        $this->belongsToItsObligation('legal_obligation_escalations');
        $this->check('legal_obligation_escalations', 'legal_obligation_escalations_says_why', "btrim(reason) <> ''");

        $this->carryForwardWhatWasAlreadyAccepted();
        $this->installTriggers();
    }

    public function down(): void
    {
        DB::statement('drop trigger if exists legal_obligation_evaluations_are_kept on legal_obligation_evaluations');
        DB::statement('drop function if exists premier_obligation_evaluation_is_kept()');
        DB::statement('drop trigger if exists legal_obligation_evidence_is_kept on legal_obligation_evidence');
        DB::statement('drop trigger if exists legal_obligation_evidence_held_is_kept on legal_obligation_evidence');
        DB::statement('drop function if exists premier_obligation_evidence_is_kept()');
        DB::statement('drop function if exists premier_obligation_evidence_on_hold()');

        Schema::dropIfExists('legal_obligation_escalations');
        Schema::dropIfExists('legal_obligation_evaluations');
        Schema::dropIfExists('legal_obligation_overrides');

        Schema::table('legal_obligation_contributions', function (Blueprint $table): void {
            $table->dropColumn(['facts_read', 'inputs_sealed']);
        });

        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_computed_status_known');
        DB::statement('ALTER TABLE legal_obligations DROP CONSTRAINT IF EXISTS legal_obligations_indication_known');
        Schema::table('legal_obligations', function (Blueprint $table): void {
            $table->dropColumn(['computed_status', 'status_because', 'status_since', 'indication', 'indicated_for']);
        });

        $this->countEvidence(accepted: false);

        foreach ([
            'legal_obligation_evidence_document_foreign', 'legal_obligation_evidence_provenance_known',
            'legal_obligation_evidence_shows_known', 'legal_obligation_evidence_review_known',
            'legal_obligation_evidence_decision_is_dated', 'legal_obligation_evidence_refusal_says_why',
            'legal_obligation_evidence_version_starts_at_one', 'legal_obligation_evidence_replaces_another',
            'legal_obligation_evidence_digest_is_one', 'legal_obligation_evidence_hold_says_why',
        ] as $constraint) {
            DB::statement('ALTER TABLE legal_obligation_evidence DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('legal_obligation_evidence', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('replaces_id');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('approval_id');
            $table->dropConstrainedForeignId('accepted_rule_version_id');
            $table->dropConstrainedForeignId('legal_hold_by');
            $table->dropColumn([
                'provenance', 'shows', 'legal_document_id', 'sha256', 'valid_until', 'version',
                'review_state', 'reviewed_at', 'review_note', 'legal_hold', 'legal_hold_reason', 'legal_hold_at',
            ]);
        });
    }

    /**
     * Evidence behind a duty already called compliant was accepted by whoever recorded it.
     *
     * That was the rule at the time: recording it with that request was the acceptance. The rows say
     * so rather than losing the status, and everything else starts as awaiting a decision.
     */
    private function carryForwardWhatWasAlreadyAccepted(): void
    {
        DB::statement(<<<'SQL'
            UPDATE legal_obligation_evidence AS evidence
            SET review_state = 'accepted',
                reviewed_at = evidence.recorded_at,
                reviewed_by = evidence.recorded_by,
                review_note = 'Accepted when it was recorded, before evidence was reviewed separately.',
                accepted_rule_version_id = obligation.determined_rule_version_id
            FROM legal_obligations AS obligation
            WHERE obligation.id = evidence.legal_obligation_id
              AND obligation.compliance_status = 'compliant'
        SQL);
    }

    private function installTriggers(): void
    {
        $this->countEvidence(accepted: true);

        // What was decided is what was read. A correction is a new version with its own decision.
        DB::unprepared(<<<'SQL'
            create or replace function premier_obligation_evidence_is_kept() returns trigger as $$
            begin
                if OLD.review_state <> 'awaiting' and (
                    NEW.kind is distinct from OLD.kind
                    or NEW.reference is distinct from OLD.reference
                    or NEW.description is distinct from OLD.description
                    or NEW.occurred_on is distinct from OLD.occurred_on
                    or NEW.recorded_at is distinct from OLD.recorded_at
                    or NEW.provenance is distinct from OLD.provenance
                    or NEW.shows is distinct from OLD.shows
                    or NEW.sha256 is distinct from OLD.sha256
                    or NEW.valid_until is distinct from OLD.valid_until
                    or NEW.version is distinct from OLD.version
                    or NEW.replaces_id is distinct from OLD.replaces_id
                    or NEW.legal_source_version_id is distinct from OLD.legal_source_version_id
                    or NEW.accepted_rule_version_id is distinct from OLD.accepted_rule_version_id
                    or NEW.legal_obligation_id is distinct from OLD.legal_obligation_id
                    or NEW.legal_entity_id is distinct from OLD.legal_entity_id
                    or (NEW.reviewed_at is distinct from OLD.reviewed_at and NEW.review_state = OLD.review_state)
                    or (NEW.legal_document_id is distinct from OLD.legal_document_id and NEW.legal_document_id is not null)
                ) then
                    raise exception 'Evidence % has been decided and cannot be edited. Record a new version of it instead.', OLD.id;
                end if;

                if OLD.review_state in ('rejected', 'replaced', 'withdrawn') and NEW.review_state <> OLD.review_state then
                    raise exception 'Evidence % is already % and stays that way.', OLD.id, OLD.review_state;
                end if;

                if OLD.review_state = 'accepted' and NEW.review_state not in ('accepted', 'replaced', 'withdrawn') then
                    raise exception 'Evidence % was accepted. It can be replaced or withdrawn, not returned to %.', OLD.id, NEW.review_state;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            create trigger legal_obligation_evidence_is_kept
                before update on legal_obligation_evidence
                for each row execute function premier_obligation_evidence_is_kept()
        SQL);

        // On delete rather than in the service, because a cascade from the entity or the obligation
        // never passes through the service.
        DB::unprepared(<<<'SQL'
            create or replace function premier_obligation_evidence_on_hold() returns trigger as $$
            begin
                if OLD.legal_hold then
                    raise exception 'Evidence % is under a legal hold and cannot be deleted, nor can what it belongs to.', OLD.id;
                end if;

                return OLD;
            end;
            $$ language plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            create trigger legal_obligation_evidence_held_is_kept
                before delete on legal_obligation_evidence
                for each row execute function premier_obligation_evidence_on_hold()
        SQL);

        // The one change allowed is the account behind it being removed.
        DB::unprepared(<<<'SQL'
            create or replace function premier_obligation_evaluation_is_kept() returns trigger as $$
            begin
                if (to_jsonb(NEW) - 'caused_by') is distinct from (to_jsonb(OLD) - 'caused_by')
                    or (NEW.caused_by is not null and NEW.caused_by is distinct from OLD.caused_by) then
                    raise exception 'Evaluation % records what was decided and is never changed.', OLD.id;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            create trigger legal_obligation_evaluations_are_kept
                before update on legal_obligation_evaluations
                for each row execute function premier_obligation_evaluation_is_kept()
        SQL);
    }

    /** The gate behind `compliant`: something recorded, and now something a person accepted. */
    private function countEvidence(bool $accepted): void
    {
        $condition = $accepted ? "and review_state = 'accepted' and shows = 'fulfilment'" : '';
        $what = $accepted
            ? 'nothing accepted as evidence shows that it was met'
            : 'nothing has been recorded as evidence that it was met';

        DB::unprepared(<<<SQL
            create or replace function premier_obligation_compliant_has_evidence() returns trigger as \$\$
            declare
                proofs integer;
            begin
                select count(*) into proofs
                from legal_obligation_evidence
                where legal_obligation_id = NEW.id {$condition};

                if proofs = 0 then
                    raise exception 'Obligation % cannot be marked compliant: {$what}. A compliant status with no evidence is a claim this platform cannot support.', NEW.id;
                end if;

                return NEW;
            end;
            \$\$ language plpgsql;
        SQL);
    }

    private function belongsToItsObligation(string $table): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %1$s_obligation_foreign '
            .'FOREIGN KEY (legal_obligation_id, legal_entity_id) '
            .'REFERENCES legal_obligations (id, legal_entity_id) ON DELETE CASCADE',
            $table,
        ));
    }

    /** @param  list<string>  $words */
    private function oneOf(string $column, array $words): string
    {
        return $column.' IN ('.implode(', ', array_map(static fn (string $word): string => "'".$word."'", $words)).')';
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
