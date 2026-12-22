<?php

declare(strict_types=1);

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The government correspondence register — V4 §23.
 *
 * One row per official item in either direction, and one row per move it makes. The letter's bytes
 * stay in the one uploader and its legal identity in `legal_documents`; this is the *exchange* —
 * what the authority wants, by when, how bad it is, and what state the transaction is in.
 *
 * ## Four of these columns say "nobody has read this yet", and that is the point
 *
 * R23.7 and R23.8 both ask for an extracted value to be unusable until a person confirms it, and
 * §35's line is "unknown is not compliant, missing is not zero". So:
 *
 *  - `requested_action` carries its citation, its confidence and its reviewer. Unreviewed, it is a
 *    model's reading of a letter and nothing may act on it.
 *  - `response_due_at` carries `response_due_state`, which has a value meaning *the letter states
 *    no deadline* that is distinct from *nobody has looked*. A null date with no state would make
 *    those two the same row, and they are the difference between "we are not sure" and "there is
 *    nothing to be sure about".
 *
 * The CHECK pair enforces it in both directions: a dated state must carry a date, and the two
 * undated states must not. A deadline nobody read cannot become a deadline by someone writing a
 * date beside `not_read`.
 *
 * `response_due_zone` exists because a deadline is a date in a place. Kuwait and the UAE are both
 * +04:00 today, which is exactly why this is easy to omit and expensive to omit: the boundary day
 * is computed in the authority's zone, not the server's, and the column is what makes that
 * reproducible when the server moves.
 *
 * ## Severity is graded, and the grade shows its work
 *
 * R23.10 asks for the grade to be explainable. `severity_inputs` holds the three values the grader
 * used — the classification's own weight, how many days were left, and whether a stated exposure
 * was present — so two readers can see why the same letter graded the way it did, and a changed
 * grade can be read against a changed input rather than against a changed opinion.
 *
 * ## The proof lives on the move, not on the row
 *
 * R23.15: `sent`, `received`, `rejected` and `accepted` are claims about the authority, and none
 * may be entered without a receipt. The proof therefore belongs to the *transition* — the row that
 * records somebody asserting it — and `legal_correspondence_events` carries it, under a CHECK that
 * refuses an external move with nothing behind it. A `proof_document_id` (a stamped receipt that
 * came through the one uploader) or, where the authority gave only a counter reference, the
 * reference plus who received it plus when. One of the two, never neither.
 *
 * The same row carries `approval_id`, because R23.16 binds a send to an approval of the exact
 * payload. The gate decides; this records which decision authorised this move, so the trail reads
 * end to end without a join through a digest.
 *
 * ## Scope
 *
 * `legal_entity_id` NOT NULL, as everywhere in this module. `company_id` is nullable and is a
 * different thing: which of the entity's ERP companies the exchange concerns, where it concerns
 * one. It narrows, it never widens — a reader reaches the row through the legal entity, and
 * `LegalEntityScope` is the gate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_correspondence', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Which ERP company it concerns, where it concerns one. Narrows, never widens.
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();

            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('legal_authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();

            $table->string('direction', 16);
            $table->string('classification', 32);

            // The authority's own file number. Theirs, not ours, and the only thing that lets a
            // clerk on the other end find the same exchange.
            $table->string('authority_reference', 128)->nullable();

            $table->string('subject', 255);
            $table->string('subject_ar', 255);

            // When it arrived, or when we issued it. §8's legal time again.
            $table->date('received_on')->nullable();
            $table->date('issued_on')->nullable();

            // ── What it demands (R23.7) ──
            $table->text('requested_action')->nullable();
            $table->text('requested_action_ar')->nullable();
            $table->string('requested_action_citation', 128)->nullable();
            $table->decimal('requested_action_confidence', 5, 4)->nullable();
            $table->foreignId('requested_action_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_action_reviewed_at')->nullable();

            // ── By when (R23.8) ──
            $table->string('response_due_state', 24)->default(CorrespondenceVocabulary::DEADLINE_NOT_READ);
            $table->timestampTz('response_due_at')->nullable();
            $table->string('response_due_zone', 64)->nullable();
            $table->string('response_due_citation', 128)->nullable();
            $table->decimal('response_due_confidence', 5, 4)->nullable();
            $table->foreignId('response_due_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('response_due_reviewed_at')->nullable();

            // ── How serious (R23.10) ──
            $table->string('severity', 16)->nullable();
            $table->text('severity_reason')->nullable();
            $table->text('severity_reason_ar')->nullable();
            $table->jsonb('severity_inputs')->nullable();

            // ── Where in its life (R23.14) ──
            $table->string('state', 24)->default(CorrespondenceVocabulary::INTERNAL_DRAFT);

            // The letter itself, as a legal document. Pinned to the same entity by the composite
            // foreign key added below, so a thread can never cite another legal person's paper.
            $table->foreignId('legal_document_id')->nullable();

            // An outgoing reply answers an incoming notice. Self-referencing, nullable, and pinned
            // to the same entity for the same reason.
            $table->unsignedBigInteger('replies_to_id')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'state'], 'legal_correspondence_by_state');
            $table->index(['legal_entity_id', 'response_due_at'], 'legal_correspondence_by_deadline');
            $table->index('replies_to_id', 'legal_correspondence_by_parent');
        });

        DB::statement('ALTER TABLE legal_correspondence ADD CONSTRAINT legal_correspondence_id_entity_unique UNIQUE (id, legal_entity_id)');

        DB::statement(<<<'SQL'
            ALTER TABLE legal_correspondence
            ADD CONSTRAINT legal_correspondence_document_foreign
            FOREIGN KEY (legal_document_id, legal_entity_id)
            REFERENCES legal_documents (id, legal_entity_id)
            ON DELETE SET NULL
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legal_correspondence
            ADD CONSTRAINT legal_correspondence_parent_foreign
            FOREIGN KEY (replies_to_id, legal_entity_id)
            REFERENCES legal_correspondence (id, legal_entity_id)
            ON DELETE SET NULL
        SQL);

        $this->check('legal_correspondence', 'legal_correspondence_direction_known', sprintf(
            'direction IN (%s)', self::quoted(CorrespondenceVocabulary::DIRECTIONS),
        ));

        $this->check('legal_correspondence', 'legal_correspondence_classification_known', sprintf(
            'classification IN (%s)', self::quoted(CorrespondenceVocabulary::CLASSIFICATIONS),
        ));

        $this->check('legal_correspondence', 'legal_correspondence_state_known', sprintf(
            'state IN (%s)', self::quoted(CorrespondenceVocabulary::STATES),
        ));

        $this->check('legal_correspondence', 'legal_correspondence_severity_known', sprintf('
            severity IS NULL OR severity IN (%s)
        ', self::quoted(CorrespondenceVocabulary::SEVERITIES)));

        // R23.10: a grade with no reason is the unexplained model opinion the requirement refuses.
        $this->check('legal_correspondence', 'legal_correspondence_severity_is_explained', '
            severity IS NULL
            OR (severity_reason IS NOT NULL AND severity_reason_ar IS NOT NULL AND severity_inputs IS NOT NULL)
        ');

        $this->check('legal_correspondence', 'legal_correspondence_deadline_state_known', sprintf(
            'response_due_state IN (%s)', self::quoted(CorrespondenceVocabulary::DEADLINE_STATES),
        ));

        // R23.8, in both directions: a dated state carries a date and a zone, and the two undated
        // states carry neither. This is the constraint that stops `unknown` quietly acquiring one.
        $this->check('legal_correspondence', 'legal_correspondence_deadline_date_matches_its_state', sprintf('
            (response_due_state IN (%s)) = (response_due_at IS NOT NULL)
        ', self::quoted(CorrespondenceVocabulary::DEADLINE_DATED)));

        $this->check('legal_correspondence', 'legal_correspondence_dated_deadline_names_a_zone', '
            response_due_at IS NULL OR response_due_zone IS NOT NULL
        ');

        // A citation and a confidence describe an extraction. Neither means anything beside a field
        // nobody has read.
        $this->check('legal_correspondence', 'legal_correspondence_deadline_extraction_is_read', "
            (response_due_citation IS NULL AND response_due_confidence IS NULL)
            OR response_due_state <> 'not_read'
        ");

        $this->check('legal_correspondence', 'legal_correspondence_action_extraction_is_present', '
            (requested_action_citation IS NULL AND requested_action_confidence IS NULL)
            OR requested_action IS NOT NULL
        ');

        // R23.7: a review attributes itself, or it is not a review.
        $this->check('legal_correspondence', 'legal_correspondence_action_review_is_attributed', '
            (requested_action_reviewed_by IS NULL) = (requested_action_reviewed_at IS NULL)
        ');

        $this->check('legal_correspondence', 'legal_correspondence_deadline_review_is_attributed', '
            (response_due_reviewed_by IS NULL) = (response_due_reviewed_at IS NULL)
        ');

        $this->check('legal_correspondence', 'legal_correspondence_replies_to_another_row', '
            replies_to_id IS NULL OR replies_to_id <> id
        ');

        Schema::create('legal_correspondence_events', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('legal_correspondence_id');

            // Denormalised so the composite foreign key below can pin the event to the same legal
            // person as its thread. `legal_risk_evidence` carries its scope for the same reason.
            $table->unsignedBigInteger('legal_entity_id');

            // Null on the row that records the thread's creation: it came from nowhere.
            $table->string('from_state', 24)->nullable();
            $table->string('to_state', 24);

            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('acted_at');
            $table->text('note')->nullable();

            // R23.16: which approval authorised this move. Only a send has one.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            // ── The proof an external claim rests on (R23.15) ──
            $table->unsignedBigInteger('proof_document_id')->nullable();
            $table->string('proof_reference', 128)->nullable();
            $table->string('proof_party', 255)->nullable();
            $table->date('proof_received_on')->nullable();

            $table->timestamps();

            $table->index(['legal_correspondence_id', 'id'], 'legal_correspondence_events_by_thread');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_correspondence_events
            ADD CONSTRAINT legal_correspondence_events_thread_foreign
            FOREIGN KEY (legal_correspondence_id, legal_entity_id)
            REFERENCES legal_correspondence (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legal_correspondence_events
            ADD CONSTRAINT legal_correspondence_events_proof_foreign
            FOREIGN KEY (proof_document_id, legal_entity_id)
            REFERENCES legal_documents (id, legal_entity_id)
            ON DELETE RESTRICT
        SQL);

        $this->check('legal_correspondence_events', 'legal_correspondence_events_states_known', sprintf('
            to_state IN (%1$s) AND (from_state IS NULL OR from_state IN (%1$s))
        ', self::quoted(CorrespondenceVocabulary::STATES)));

        $this->check('legal_correspondence_events', 'legal_correspondence_events_moved_somewhere', '
            from_state IS NULL OR from_state <> to_state
        ');

        /*
         * R23.15, at the schema. An external status without a receipt is the thing the owner's own
         * bullet forbids, and a service-layer check alone would leave a direct insert able to
         * assert that an authority accepted a filing it never saw.
         */
        $this->check('legal_correspondence_events', 'legal_correspondence_events_external_states_carry_proof', sprintf('
            to_state NOT IN (%s)
            OR proof_document_id IS NOT NULL
            OR (proof_reference IS NOT NULL AND proof_party IS NOT NULL AND proof_received_on IS NOT NULL)
        ', self::quoted(CorrespondenceVocabulary::EXTERNAL)));
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_correspondence_events');
        Schema::dropIfExists('legal_correspondence');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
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
