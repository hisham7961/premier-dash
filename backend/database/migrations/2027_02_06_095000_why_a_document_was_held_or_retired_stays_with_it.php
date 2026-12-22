<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Why a document was held, let go of or taken out of use is kept with the document.
 *
 * The reason for taking one out of use was asked for and written on the audit trail alone, where
 * whoever reads the document could not see it and everybody who reads the trail could. The reason
 * for lifting a hold was asked for and kept nowhere, and lifting one erased why it had been placed.
 *
 * What the trail already says is copied here, so that a document retired last month has its reason
 * too. A row is added and never changed; the account it names may still be deleted from under it.
 */
return new class extends Migration
{
    private const DECISIONS = "'hold_placed', 'hold_lifted', 'retired'";

    public function up(): void
    {
        Schema::create('legal_document_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_document_id');

            $table->string('decision', 16);
            // Null only for a decision older than this table whose words nobody kept.
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at');

            $table->index(['legal_document_id', 'id'], 'legal_document_decisions_in_order');
        });

        DB::statement('
            ALTER TABLE legal_document_decisions ADD CONSTRAINT legal_document_decisions_document_foreign
            FOREIGN KEY (legal_document_id, legal_entity_id) REFERENCES legal_documents (id, legal_entity_id) ON DELETE CASCADE
        ');
        DB::statement(sprintf(
            'ALTER TABLE legal_document_decisions ADD CONSTRAINT legal_document_decisions_known CHECK (decision IN (%s))',
            self::DECISIONS,
        ));
        DB::statement("
            ALTER TABLE legal_document_decisions ADD CONSTRAINT legal_document_decisions_a_reason_has_words
            CHECK (reason IS NULL OR btrim(reason) <> '')
        ");

        $this->bringWhatTheTrailSays();

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION legal_document_decisions_stay_as_recorded() RETURNS trigger AS $$
            BEGIN
                IF ROW(NEW.legal_document_id, NEW.legal_entity_id, NEW.decision, NEW.reason, NEW.decided_at)
                   IS DISTINCT FROM
                   ROW(OLD.legal_document_id, OLD.legal_entity_id, OLD.decision, OLD.reason, OLD.decided_at)
                   OR (NEW.decided_by IS NOT NULL AND NEW.decided_by IS DISTINCT FROM OLD.decided_by)
                THEN
                    RAISE EXCEPTION 'why a document was held or retired stays as it was recorded; a change of mind is a new decision'
                        USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_document_decisions_stay_as_recorded
                BEFORE UPDATE ON legal_document_decisions
                FOR EACH ROW EXECUTE FUNCTION legal_document_decisions_stay_as_recorded();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_document_decisions');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_document_decisions_stay_as_recorded();');
    }

    private function bringWhatTheTrailSays(): void
    {
        DB::statement(sprintf(<<<'SQL'
            INSERT INTO legal_document_decisions (legal_entity_id, legal_document_id, decision, reason, decided_by, decided_at)
            SELECT d.legal_entity_id, d.id, replace(a.action, 'legal.document.', ''), nullif(btrim(a.context ->> 'reason'), ''),
                   a.user_id, a.created_at AT TIME ZONE 'UTC'
            FROM audit_logs a
            JOIN legal_documents d ON d.id::text = a.subject_id
            WHERE a.subject_type = 'App\Models\LegalDocument'
              AND a.action LIKE 'legal.document.%%'
              AND replace(a.action, 'legal.document.', '') IN (%s)
            ORDER BY a.id
        SQL, self::DECISIONS));

        // A hold that stands has its reason on the document, whether or not the trail repeated it.
        DB::statement(<<<'SQL'
            UPDATE legal_document_decisions held SET reason = d.legal_hold_reason
            FROM legal_documents d
            WHERE d.id = held.legal_document_id AND d.legal_hold AND held.reason IS NULL AND btrim(d.legal_hold_reason) <> ''
              AND held.id = (SELECT max(id) FROM legal_document_decisions WHERE legal_document_id = d.id AND decision = 'hold_placed')
        SQL);
    }
};
