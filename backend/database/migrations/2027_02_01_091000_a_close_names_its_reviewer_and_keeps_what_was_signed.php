<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a financial close was missing between "somebody opened it" and "somebody signed it".
 *
 * - The reviewer a period is waiting for, named on the period.
 * - Explanations: a ledger check can find something that is right, and until somebody could say so
 *   one such finding held a close for ever. An explanation answers one exact finding, identified by
 *   a digest of what the check saw. If the finding changes, the explanation no longer matches it.
 * - Supporting documents, bound to the period or to one checklist step. The bytes go through the
 *   attachment pipeline that already exists, so `ai_attachments` learns a third kind of owner.
 * - Calculation artifacts: the figures a decision was taken on, stored as text and never edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_closing_periods', function (Blueprint $table): void {
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewer_assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewer_assigned_at')->nullable();
        });

        $this->check('legal_closing_periods', 'legal_closing_periods_reviewer_is_dated', <<<'SQL'
            reviewer_id IS NULL OR reviewer_assigned_at IS NOT NULL
        SQL);

        Schema::create('legal_closing_explanations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');

            $table->string('check_key', 64);
            // What the check had found, so the same words cannot cover a different finding later.
            $table->char('finding_digest', 64);
            $table->text('explanation');

            $table->foreignId('explained_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('explained_at');
            $table->timestampsTz();

            $table->unique(['closing_period_id', 'check_key', 'finding_digest'], 'legal_closing_explanations_unique_finding');
            $table->index(['company_id', 'closing_period_id']);
        });

        $this->belongsToPeriod('legal_closing_explanations');
        $this->check('legal_closing_explanations', 'legal_closing_explanations_digest_is_lowercase_hex', <<<'SQL'
            finding_digest ~ '^[0-9a-f]{64}$'
        SQL);
        $this->check('legal_closing_explanations', 'legal_closing_explanations_says_something', <<<'SQL'
            btrim(explanation) <> ''
        SQL);

        // A file belongs to one thing: a conversation, a legal entity, or the close of one book.
        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->foreignId('closing_period_id')->nullable()
                ->constrained('legal_closing_periods')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT ai_attachments_has_exactly_one_owner');
        $this->check('ai_attachments', 'ai_attachments_has_exactly_one_owner', <<<'SQL'
            num_nonnulls(ai_conversation_id, legal_entity_id, closing_period_id) = 1
        SQL);

        Schema::create('legal_closing_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');

            // Null for a document that supports the period as a whole.
            $table->string('item_key', 64)->nullable();

            $table->foreignId('ai_attachment_id')->constrained('ai_attachments')->cascadeOnDelete();

            $table->foreignId('attached_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('attached_at');
            $table->timestampsTz();

            $table->unique('ai_attachment_id', 'legal_closing_documents_one_row_per_file');
            $table->index(['company_id', 'closing_period_id']);
        });

        $this->belongsToPeriod('legal_closing_documents');

        Schema::create('calculation_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // What was calculated (`closing_snapshot`) and for what (`closing_period:12`).
            $table->string('kind', 48);
            $table->string('subject', 96);

            /*
             * The digest of the question: the metrics, the scope, the version of the metric
             * definitions, the versions of the rules, and the instant the source was read. The same
             * question with the same answer finds the same row. A changed rule version is another
             * question, and a changed answer is another row beside the first one.
             */
            $table->char('artifact_key', 64);

            $table->jsonb('metric_ids');
            $table->char('scope_fingerprint', 64);
            $table->string('engine_version', 64);
            $table->jsonb('rule_pack_versions');
            $table->timestampTz('as_of')->nullable();

            // Text and not jsonb: Postgres reorders the keys of a jsonb value and rewrites its
            // numbers, and the stored bytes are what the digest is taken over.
            $table->text('payload');
            $table->char('payload_digest', 64);
            $table->jsonb('inputs');
            $table->jsonb('record_references');

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');

            $table->unique(['company_id', 'artifact_key', 'payload_digest'], 'calculation_artifacts_one_per_answer');
            $table->index(['company_id', 'subject', 'id']);
        });

        foreach (['artifact_key', 'scope_fingerprint', 'payload_digest'] as $column) {
            $this->check('calculation_artifacts', "calculation_artifacts_{$column}_is_lowercase_hex", <<<SQL
                {$column} ~ '^[0-9a-f]{64}$'
            SQL);
        }

        // What somebody signed cannot be edited by a later release or a hurried fix. The author may
        // be cleared when their account is deleted, and that is the only change allowed.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_calculation_artifact_is_final() RETURNS trigger AS $$
            BEGIN
                IF (to_jsonb(NEW) - 'created_by') IS DISTINCT FROM (to_jsonb(OLD) - 'created_by') THEN
                    RAISE EXCEPTION 'a calculation artifact is never edited: store another one';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER calculation_artifacts_are_final
            BEFORE UPDATE ON calculation_artifacts
            FOR EACH ROW
            EXECUTE FUNCTION premier_calculation_artifact_is_final();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS calculation_artifacts_are_final ON calculation_artifacts;
            DROP FUNCTION IF EXISTS premier_calculation_artifact_is_final();
        SQL);

        Schema::dropIfExists('calculation_artifacts');
        Schema::dropIfExists('legal_closing_documents');

        DB::statement('DELETE FROM ai_attachments WHERE closing_period_id IS NOT NULL');
        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT ai_attachments_has_exactly_one_owner');
        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closing_period_id');
        });
        $this->check('ai_attachments', 'ai_attachments_has_exactly_one_owner', <<<'SQL'
            (ai_conversation_id IS NOT NULL) <> (legal_entity_id IS NOT NULL)
        SQL);

        Schema::dropIfExists('legal_closing_explanations');

        DB::statement('ALTER TABLE legal_closing_periods DROP CONSTRAINT legal_closing_periods_reviewer_is_dated');
        Schema::table('legal_closing_periods', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewer_id');
            $table->dropConstrainedForeignId('reviewer_assigned_by');
            $table->dropColumn('reviewer_assigned_at');
        });
    }

    /** The composite key into the period, so a child row cannot name another company's close. */
    private function belongsToPeriod(string $table): void
    {
        DB::statement(<<<SQL
            ALTER TABLE {$table}
            ADD CONSTRAINT {$table}_period_foreign
            FOREIGN KEY (closing_period_id, company_id)
            REFERENCES legal_closing_periods (id, company_id)
            ON DELETE CASCADE
        SQL);
    }

    private function check(string $table, string $name, string $expression): void
    {
        $expression = trim($expression);

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
