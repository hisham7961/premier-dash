<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a source said each time it was read, what differs, and what a person decided about it.
 *
 * Until now a check kept two digests and threw the words away, so "the text changed" was a claim
 * nobody could look at. The words are now kept once and never edited, a difference is stored passage
 * by passage beside the two texts it compares, and it stays a question until somebody has answered it.
 *
 * Law is public, so none of the first four tables names a company, an entity or a reader's scope.
 * What a change means for one entity is in the last three, and those are read through the entity.
 */
return new class extends Migration
{
    private const CAME_FROM = ['fetched', 'uploaded', 'typed'];

    private const TEXT_STATES = ['read', 'not_kept', 'no_text_layer', 'unreadable_text', 'empty', 'unsupported', 'failed'];

    private const CHANGE_KINDS = [
        'unclassified', 'amendment', 'repeal', 'new_instrument', 'future_effective', 'correction', 'reissue',
    ];

    private const RECOMMENDATIONS = ['review_rule', 'amend_rule', 'end_rule', 'new_rule', 'record_text'];

    public function up(): void
    {
        $this->letAFileBelongToASource();

        // Who reads what changes in it. Named once by a person, so that the work a scheduled reading
        // opens has somebody accountable for putting it on somebody's list.
        Schema::table('legal_sources', function (Blueprint $table): void {
            $table->foreignId('reader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reader_named_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reader_named_at')->nullable();
            $table->index('reader_id');
        });

        Schema::create('legal_source_texts', function (Blueprint $table): void {
            $table->id();
            // Goes with a source registered by mistake, and only with it. The trigger below refuses
            // every other way of deleting one, and an accepted version refuses the source's going.
            $table->foreignId('legal_source_id')->constrained('legal_sources')->cascadeOnDelete();

            // Read over the network, uploaded, or typed by a person. A text a model wrote has no
            // word here, so it cannot be stored as what a source said.
            $table->string('came_from', 16);
            $table->foreignId('legal_source_check_id')->nullable()->constrained('legal_source_checks')->noActionOnDelete();
            $table->foreignId('ai_attachment_id')->nullable()->constrained('ai_attachments')->restrictOnDelete();
            $table->timestampTz('obtained_at');
            $table->foreignId('obtained_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('original_name')->nullable();
            $table->string('content_type', 128)->nullable();
            $table->unsignedInteger('bytes');
            $table->char('file_digest', 64);

            $table->string('state', 24);
            $table->text('body')->nullable();
            $table->char('body_digest', 64)->nullable();
            $table->char('normalised_digest', 64)->nullable();
            // What the text tried to say to an assistant, if anything. Shown to whoever reads it.
            $table->jsonb('flags')->default(DB::raw("'[]'::jsonb"));
            $table->boolean('truncated')->default(false);
            $table->unsignedInteger('pages')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['legal_source_id', 'obtained_at'], 'legal_source_texts_by_source');
            $table->index('legal_source_check_id');
            $table->index('ai_attachment_id');
        });

        $this->check('legal_source_texts', 'legal_source_texts_came_from_known', $this->oneOf('came_from', self::CAME_FROM));
        $this->check('legal_source_texts', 'legal_source_texts_state_known', $this->oneOf('state', self::TEXT_STATES));
        $this->check('legal_source_texts', 'legal_source_texts_says_how_it_came', <<<'SQL'
            (came_from <> 'fetched' OR legal_source_check_id IS NOT NULL)
            AND (came_from <> 'uploaded' OR ai_attachment_id IS NOT NULL)
        SQL);
        $this->check('legal_source_texts', 'legal_source_texts_words_only_when_read', <<<'SQL'
            (state = 'read') = (body IS NOT NULL) AND (body IS NULL) = (body_digest IS NULL)
        SQL);
        $this->check('legal_source_texts', 'legal_source_texts_can_be_compared', <<<'SQL'
            state NOT IN ('read', 'not_kept') OR normalised_digest IS NOT NULL
        SQL);
        $this->check('legal_source_texts', 'legal_source_texts_digests_are_hex', <<<'SQL'
            file_digest ~ '^[0-9a-f]{64}$'
            AND (body_digest IS NULL OR body_digest ~ '^[0-9a-f]{64}$')
            AND (normalised_digest IS NULL OR normalised_digest ~ '^[0-9a-f]{64}$')
        SQL);

        Schema::table('legal_source_checks', function (Blueprint $table): void {
            // The copy a look was compared with, where the version in force kept no words to compare.
            $table->foreignId('compared_to_text_id')->nullable()->constrained('legal_source_texts')->noActionOnDelete();
            $table->index('compared_to_text_id');
        });
        DB::statement('ALTER TABLE legal_source_checks DROP CONSTRAINT legal_source_checks_change_is_answerable');
        $this->check('legal_source_checks', 'legal_source_checks_change_is_answerable', <<<'SQL'
            (changed IS NULL)
            OR (outcome = 'fetched' AND normalised_digest IS NOT NULL
                AND (compared_to_version_id IS NOT NULL OR compared_to_text_id IS NOT NULL))
        SQL);

        Schema::table('legal_source_versions', function (Blueprint $table): void {
            $table->foreignId('legal_source_text_id')->nullable()->constrained('legal_source_texts')->noActionOnDelete();
            $table->string('text_came_from', 16)->default('typed');
            $table->timestampTz('superseded_at')->nullable();
            $table->index('legal_source_text_id');
        });
        $this->check('legal_source_versions', 'legal_source_versions_text_came_from_known', $this->oneOf('text_came_from', self::CAME_FROM));

        // When a version started and stopped being this platform's answer, which is not when the law
        // did. Both are needed to say what was known on a past day.
        Schema::table('legal_rule_versions', function (Blueprint $table): void {
            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('superseded_at')->nullable();
        });
        $this->dateWhatIsAlreadyThere();

        Schema::create('legal_source_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_id')->constrained('legal_sources')->restrictOnDelete();
            $table->timestampTz('detected_at');
            $table->string('found_by', 16);
            $table->foreignId('legal_source_check_id')->nullable()->constrained('legal_source_checks')->restrictOnDelete();

            $table->foreignId('before_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->foreignId('before_text_id')->nullable()->constrained('legal_source_texts')->restrictOnDelete();
            $table->foreignId('after_text_id')->constrained('legal_source_texts')->restrictOnDelete();
            $table->char('after_digest', 64);
            $table->jsonb('comparison');

            $table->string('change_kind', 24)->default('unclassified');
            $table->date('takes_effect_on')->nullable();
            $table->text('reading_note')->nullable();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('read_at')->nullable();

            $table->foreignId('recorded_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();

            $table->string('state', 16)->default('open');
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['state', 'detected_at'], 'legal_source_changes_queue');
            $table->index('legal_source_check_id');
            $table->index('before_version_id');
            $table->index('before_text_id');
            $table->index('after_text_id');
            $table->index('recorded_version_id');
            $table->index('approval_id');
        });

        $this->check('legal_source_changes', 'legal_source_changes_found_by_known', "found_by IN ('monitoring', 'upload', 'typed')");
        $this->check('legal_source_changes', 'legal_source_changes_kind_known', $this->oneOf('change_kind', self::CHANGE_KINDS));
        $this->check('legal_source_changes', 'legal_source_changes_state_known', "state IN ('open', 'accepted', 'refused')");
        $this->check('legal_source_changes', 'legal_source_changes_compares_two_things', 'before_version_id IS NOT NULL OR before_text_id IS NOT NULL');
        $this->check('legal_source_changes', 'legal_source_changes_reading_is_dated', <<<'SQL'
            (change_kind = 'unclassified') = (read_at IS NULL)
        SQL);
        $this->check('legal_source_changes', 'legal_source_changes_future_names_its_day', <<<'SQL'
            change_kind <> 'future_effective' OR takes_effect_on IS NOT NULL
        SQL);
        $this->check('legal_source_changes', 'legal_source_changes_decision_is_whole', <<<'SQL'
            state = 'open' OR (decided_at IS NOT NULL AND approval_id IS NOT NULL AND change_kind <> 'unclassified')
        SQL);
        // The same new words against the same version are one change however often they are read.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legal_source_changes_one_per_difference
            ON legal_source_changes (legal_source_id, after_digest, COALESCE(before_version_id, 0))
        SQL);

        Schema::create('legal_change_recommendations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_change_id')->constrained('legal_source_changes')->restrictOnDelete();
            $table->string('kind', 24);
            $table->foreignId('legal_rule_id')->nullable()->constrained('legal_rules')->restrictOnDelete();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->string('article')->nullable();
            $table->text('what')->nullable();
            // The rule version it would draft: its outcome, its dates and the pack version it goes in.
            $table->jsonb('proposed')->nullable();
            $table->string('provenance', 16);
            $table->decimal('confidence', 4, 3)->nullable();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('state', 16)->default('proposed');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('drafted_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->timestamps();

            $table->index(['legal_source_change_id', 'state'], 'legal_change_recommendations_by_change');
            $table->index('legal_rule_id');
            $table->index('legal_rule_version_id');
            $table->index('drafted_version_id');
        });

        $this->check('legal_change_recommendations', 'legal_change_recommendations_kind_known', $this->oneOf('kind', self::RECOMMENDATIONS));
        $this->check('legal_change_recommendations', 'legal_change_recommendations_provenance_known', "provenance IN ('derived', 'person', 'ai_proposed')");
        $this->check('legal_change_recommendations', 'legal_change_recommendations_state_known', "state IN ('proposed', 'accepted', 'rejected')");
        $this->check('legal_change_recommendations', 'legal_change_recommendations_decision_is_dated', "(state = 'proposed') = (decided_at IS NULL)");
        $this->check('legal_change_recommendations', 'legal_change_recommendations_says_what', "provenance = 'derived' OR btrim(coalesce(what, '')) <> ''");
        $this->check('legal_change_recommendations', 'legal_change_recommendations_names_a_rule', "kind IN ('new_rule', 'record_text') OR legal_rule_version_id IS NOT NULL");
        $this->check('legal_change_recommendations', 'legal_change_recommendations_drafts_when_accepted', "drafted_version_id IS NULL OR state = 'accepted'");
        $this->check('legal_change_recommendations', 'legal_change_recommendations_confidence_is_a_guess', <<<'SQL'
            confidence IS NULL OR (provenance = 'ai_proposed' AND confidence >= 0 AND confidence <= 1)
        SQL);

        Schema::create('legal_evidence_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_id')->constrained('legal_sources')->cascadeOnDelete();
            $table->foreignId('legal_source_check_id')->nullable()->constrained('legal_source_checks')->nullOnDelete();
            $table->string('why', 32);
            $table->timestampTz('asked_at');
            $table->string('state', 16)->default('open');
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('answered_at')->nullable();
            $table->foreignId('legal_source_text_id')->nullable()->constrained('legal_source_texts')->noActionOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['state', 'asked_at'], 'legal_evidence_requests_queue');
            $table->index('legal_source_id');
            $table->index('legal_source_check_id');
            $table->index('legal_source_text_id');
        });

        $this->check('legal_evidence_requests', 'legal_evidence_requests_state_known', "state IN ('open', 'answered', 'withdrawn')");
        $this->check('legal_evidence_requests', 'legal_evidence_requests_answer_is_dated', "(state = 'open') = (answered_at IS NULL)");
        $this->check('legal_evidence_requests', 'legal_evidence_requests_answered_with_a_text', "state <> 'answered' OR legal_source_text_id IS NOT NULL");
        DB::statement("CREATE UNIQUE INDEX legal_evidence_requests_one_open ON legal_evidence_requests (legal_source_id) WHERE state = 'open'");

        $this->perEntity();
        $this->installTriggers();
    }

    /** What a change means for one legal entity, read through that entity and never beside another's. */
    private function perEntity(): void
    {
        Schema::create('legal_change_impacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_change_id')->constrained('legal_source_changes')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->jsonb('reasons');
            $table->jsonb('activities')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('rule_version_ids')->default(DB::raw("'[]'::jsonb"));
            $table->timestampTz('assessed_at');
            $table->timestamps();

            $table->unique(['legal_source_change_id', 'legal_entity_id'], 'legal_change_impacts_one_per_entity');
            $table->index('legal_entity_id');
        });

        Schema::create('legal_monitoring_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('subject', 48);
            // The day, week, month, quarter or year it answers for, or the event that asked for it.
            $table->string('slot', 64);
            $table->string('cause', 24);
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->foreignId('legal_source_change_id')->nullable()->constrained('legal_source_changes')->restrictOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('state', 16);
            $table->string('why', 64)->nullable();
            $table->unsignedInteger('found')->default(0);
            // Which records it found or moved, by kind and id. Never what they say.
            $table->jsonb('touched')->default(DB::raw("'[]'::jsonb"));
            $table->string('research', 32)->default('off');
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'subject', 'slot'], 'legal_monitoring_runs_one_per_slot');
            $table->index(['subject', 'started_at'], 'legal_monitoring_runs_by_subject');
            $table->index('legal_rule_version_id');
            $table->index('legal_source_change_id');
        });

        $this->check('legal_monitoring_runs', 'legal_monitoring_runs_cause_known', "cause IN ('schedule', 'rule_change', 'source_change', 'fact_change', 'asked')");
        $this->check('legal_monitoring_runs', 'legal_monitoring_runs_state_known', "state IN ('running', 'finished', 'failed', 'refused')");
        $this->check('legal_monitoring_runs', 'legal_monitoring_runs_says_why_not', "state NOT IN ('failed', 'refused') OR why IS NOT NULL");
        $this->check('legal_monitoring_runs', 'legal_monitoring_runs_ends', "(state = 'running') = (finished_at IS NULL)");
        $this->check('legal_monitoring_runs', 'legal_monitoring_runs_research_known', "research IN ('off', 'not_needed', 'done', 'stopped_at_the_ceiling', 'unavailable')");

        Schema::create('legal_restatements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            // What it was worked out under, which stays true of it, and what governs its dates now.
            $table->foreignId('was_under_version_id')->constrained('legal_rule_versions')->restrictOnDelete();
            $table->foreignId('now_under_version_id')->constrained('legal_rule_versions')->restrictOnDelete();
            $table->string('period_key', 32)->nullable();
            $table->timestampTz('noticed_at');

            $table->string('state', 16)->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(
                ['subject_type', 'subject_id', 'was_under_version_id', 'now_under_version_id'],
                'legal_restatements_one_per_version',
            );
            $table->index(['legal_entity_id', 'state'], 'legal_restatements_queue');
            $table->index('was_under_version_id');
            $table->index('now_under_version_id');
        });

        $this->check('legal_restatements', 'legal_restatements_subject_known', "subject_type IN ('legal_obligation', 'legal_audit_period')");
        $this->check('legal_restatements', 'legal_restatements_state_known', "state IN ('open', 'left_as_it_was', 'to_be_corrected')");
        $this->check('legal_restatements', 'legal_restatements_review_is_dated', "(state = 'open') = (reviewed_at IS NULL)");
        $this->check('legal_restatements', 'legal_restatements_names_two_versions', 'was_under_version_id <> now_under_version_id');
    }

    public function down(): void
    {
        foreach (['legal_restatements', 'legal_monitoring_runs', 'legal_change_impacts'] as $table) {
            Schema::dropIfExists($table);
        }

        foreach ([
            ['legal_source_changes_are_kept', 'legal_source_changes'],
            ['legal_source_texts_are_kept', 'legal_source_texts'],
        ] as [$trigger, $table]) {
            DB::statement(sprintf('drop trigger if exists %s on %s', $trigger, $table));
        }

        DB::statement('drop function if exists premier_source_change_is_kept()');
        DB::statement('drop function if exists premier_source_text_is_kept()');
        $this->freezeVersions(false);

        Schema::dropIfExists('legal_evidence_requests');
        Schema::dropIfExists('legal_change_recommendations');
        Schema::dropIfExists('legal_source_changes');

        Schema::table('legal_rule_versions', function (Blueprint $table): void {
            $table->dropColumn(['activated_at', 'superseded_at']);
        });
        DB::statement('ALTER TABLE legal_source_versions DROP CONSTRAINT IF EXISTS legal_source_versions_text_came_from_known');
        Schema::table('legal_source_versions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('legal_source_text_id');
            $table->dropColumn(['text_came_from', 'superseded_at']);
        });

        // A look compared with a kept copy has nothing to be compared with once the copies are gone.
        DB::statement('UPDATE legal_source_checks SET changed = NULL, reviewed_at = NULL WHERE compared_to_version_id IS NULL');
        DB::statement('ALTER TABLE legal_source_checks DROP CONSTRAINT legal_source_checks_change_is_answerable');
        Schema::table('legal_source_checks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('compared_to_text_id');
        });
        $this->check('legal_source_checks', 'legal_source_checks_change_is_answerable', <<<'SQL'
            (changed IS NULL)
            OR (outcome = 'fetched' AND normalised_digest IS NOT NULL AND compared_to_version_id IS NOT NULL)
        SQL);

        Schema::dropIfExists('legal_source_texts');
        Schema::table('legal_sources', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reader_id');
            $table->dropConstrainedForeignId('reader_named_by');
            $table->dropColumn('reader_named_at');
        });

        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT IF EXISTS ai_attachments_has_exactly_one_owner');
        DB::table('ai_attachments')->whereNotNull('legal_source_id')->delete();
        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('legal_source_id');
        });
        $this->aFileHasOneOwner();
    }

    /** The one uploader and the one store, with one more owner: a published text belongs to its source. */
    private function letAFileBelongToASource(): void
    {
        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->foreignId('legal_source_id')->nullable()->after('legal_entity_id')
                ->constrained('legal_sources')->restrictOnDelete();
            $table->index(['legal_source_id', 'id'], 'ai_attachments_by_legal_source');
        });

        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT ai_attachments_has_exactly_one_owner');
        $this->aFileHasOneOwner();
    }

    /** Counted over every owner a file may have by now, so that adding one never forgets another. */
    private function aFileHasOneOwner(): void
    {
        $owners = array_filter(
            ['ai_conversation_id', 'legal_entity_id', 'closing_period_id', 'legal_source_id'],
            static fn (string $column): bool => Schema::hasColumn('ai_attachments', $column),
        );

        DB::statement('ALTER TABLE ai_attachments ADD CONSTRAINT ai_attachments_has_exactly_one_owner'
            .' CHECK (num_nonnulls('.implode(', ', $owners).') = 1)');
    }

    /** From what the approvals and the chain already say. Nothing is guessed where they are silent. */
    private function dateWhatIsAlreadyThere(): void
    {
        DB::statement(<<<'SQL'
            UPDATE legal_rule_versions AS version
            SET activated_at = COALESCE(
                (SELECT approval.consumed_at FROM approvals AS approval WHERE approval.id = version.approval_id),
                version.reviewed_at,
                version.recorded_at
            )
            WHERE version.status IN ('active', 'superseded')
        SQL);
        DB::statement(<<<'SQL'
            UPDATE legal_rule_versions AS version
            SET superseded_at = successor.activated_at
            FROM legal_rule_versions AS successor
            WHERE successor.id = version.superseded_by_id AND version.status = 'superseded'
        SQL);
        DB::statement(<<<'SQL'
            UPDATE legal_source_versions AS version
            SET superseded_at = successor.reviewed_at
            FROM legal_source_versions AS successor
            WHERE successor.id = version.superseded_by_id AND version.status = 'superseded'
        SQL);
    }

    private function installTriggers(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_source_text_is_kept() returns trigger as $$
            begin
                if TG_OP = 'DELETE' then
                    if exists (select 1 from legal_sources where id = OLD.legal_source_id) then
                        raise exception 'Source text % is what a source said on a day and is never deleted.', OLD.id;
                    end if;

                    return OLD;
                end if;

                if (to_jsonb(NEW) - 'obtained_by') is distinct from (to_jsonb(OLD) - 'obtained_by')
                    or (NEW.obtained_by is not null and NEW.obtained_by is distinct from OLD.obtained_by) then
                    raise exception 'Source text % is what a source said on a day and is never changed.', OLD.id;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);
        DB::statement(<<<'SQL'
            create trigger legal_source_texts_are_kept
                before update or delete on legal_source_texts
                for each row execute function premier_source_text_is_kept()
        SQL);

        DB::unprepared(<<<'SQL'
            create or replace function premier_source_change_is_kept() returns trigger as $$
            begin
                if TG_OP = 'DELETE' then
                    raise exception 'Change % is a record of what differed and is never deleted.', OLD.id;
                end if;

                if NEW.legal_source_id is distinct from OLD.legal_source_id
                    or NEW.detected_at is distinct from OLD.detected_at
                    or NEW.found_by is distinct from OLD.found_by
                    or NEW.legal_source_check_id is distinct from OLD.legal_source_check_id
                    or NEW.before_version_id is distinct from OLD.before_version_id
                    or NEW.before_text_id is distinct from OLD.before_text_id
                    or NEW.after_text_id is distinct from OLD.after_text_id
                    or NEW.after_digest is distinct from OLD.after_digest
                    or NEW.comparison::text is distinct from OLD.comparison::text
                then
                    raise exception 'Change % compares two texts that do not move, and neither does the comparison.', OLD.id;
                end if;

                if OLD.state <> 'open' and (
                    NEW.state is distinct from OLD.state
                    or NEW.change_kind is distinct from OLD.change_kind
                    or NEW.takes_effect_on is distinct from OLD.takes_effect_on
                    or NEW.decided_at is distinct from OLD.decided_at
                    or NEW.approval_id is distinct from OLD.approval_id
                ) then
                    raise exception 'Change % has been decided and stays that way.', OLD.id;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);
        DB::statement(<<<'SQL'
            create trigger legal_source_changes_are_kept
                before update or delete on legal_source_changes
                for each row execute function premier_source_change_is_kept()
        SQL);

        $this->freezeVersions(true);
    }

    /** Where an accepted text came from is part of what was accepted. */
    private function freezeVersions(bool $withItsOrigin): void
    {
        $origin = $withItsOrigin
            ? 'OR NEW.legal_source_text_id IS DISTINCT FROM OLD.legal_source_text_id OR NEW.text_came_from IS DISTINCT FROM OLD.text_came_from'
            : '';

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION premier_legal_source_version_is_immutable() RETURNS trigger AS \$\$
            BEGIN
                IF NEW.legal_source_id IS DISTINCT FROM OLD.legal_source_id
                    OR NEW.version_label IS DISTINCT FROM OLD.version_label
                    OR NEW.document_identifier IS DISTINCT FROM OLD.document_identifier
                    OR NEW.article_section IS DISTINCT FROM OLD.article_section
                    OR NEW.original_text IS DISTINCT FROM OLD.original_text
                    OR NEW.evidence_reference IS DISTINCT FROM OLD.evidence_reference
                    OR NEW.content_digest IS DISTINCT FROM OLD.content_digest
                    OR NEW.normalised_digest IS DISTINCT FROM OLD.normalised_digest
                    OR NEW.original_language IS DISTINCT FROM OLD.original_language
                    OR NEW.translation IS DISTINCT FROM OLD.translation
                    OR NEW.translation_language IS DISTINCT FROM OLD.translation_language
                    OR NEW.interpretation IS DISTINCT FROM OLD.interpretation
                    OR NEW.published_on IS DISTINCT FROM OLD.published_on
                    OR NEW.effective_from IS DISTINCT FROM OLD.effective_from
                    OR NEW.effective_to IS DISTINCT FROM OLD.effective_to
                    OR NEW.retrieved_at IS DISTINCT FROM OLD.retrieved_at
                    OR NEW.applicability_note IS DISTINCT FROM OLD.applicability_note
                    OR NEW.exceptions_note IS DISTINCT FROM OLD.exceptions_note
                    OR NEW.verification_state IS DISTINCT FROM OLD.verification_state
                    OR NEW.confidence IS DISTINCT FROM OLD.confidence
                    OR NEW.reviewed_by IS DISTINCT FROM OLD.reviewed_by
                    OR NEW.reviewed_at IS DISTINCT FROM OLD.reviewed_at
                    OR NEW.supersedes_id IS DISTINCT FROM OLD.supersedes_id
                    OR NEW.change_kind IS DISTINCT FROM OLD.change_kind
                    OR NEW.approval_id IS DISTINCT FROM OLD.approval_id
                    OR NEW.recorded_by IS DISTINCT FROM OLD.recorded_by
                    OR NEW.recorded_at IS DISTINCT FROM OLD.recorded_at
                    {$origin}
                THEN
                    RAISE EXCEPTION
                        'legal_source_versions row % is accepted and its content cannot be changed; '
                        'record a new version that supersedes it', OLD.id
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            \$\$ LANGUAGE plpgsql;
        SQL);
    }

    /** @param  list<string>  $words */
    private function oneOf(string $column, array $words): string
    {
        return sprintf('%s IN (%s)', $column, implode(', ', array_map(static fn (string $word): string => "'".$word."'", $words)));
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
