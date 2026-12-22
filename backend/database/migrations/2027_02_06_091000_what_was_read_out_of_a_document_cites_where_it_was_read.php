<?php

declare(strict_types=1);

use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\Clause;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reading a document, and what each reading is allowed to say.
 *
 * ## Four records, because they are four different claims
 *
 *  - `legal_document_extractions` is a reading: which reader, which revision of it, what words came
 *    out, from which bytes. A second reading is a second row, so "what did we think this said in
 *    March" keeps its answer after a better reader arrives.
 *  - A value on `legal_entity_facts` is something the document says about itself: a number, a date,
 *    a name. It is the fact store that already exists, widened, because it already keeps a proposal
 *    apart from a verified fact and a second store would have to learn to.
 *  - `legal_document_findings` is a clause that was found in a contract, or the statement that no
 *    passage of that kind was found. The second is a row and not an absence of rows.
 *  - `legal_document_links` says which other records this paper bears on.
 *
 * ## A value names its place
 *
 * A CHECK refuses a document's value with no line. Where the reader knows the pages the page is
 * there too, and where it does not the column is null: a page nobody established is not written.
 *
 * ## `effective_from` becomes nullable, for these rows only
 *
 * A date printed on a letter is not a fact that became true in law on a day. Every engine asks
 * "what was true on this date", and a null never answers that, so a value read off paper cannot
 * drift into a calculation by having a date invented for it.
 *
 * ## The hold is in the database as well
 *
 * A cascade and a bare `UPDATE` run no model hook. Three triggers say what the models say.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_document_extractions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_document_id');
            $table->unsignedInteger('version');

            $table->string('state', 24);
            $table->string('failure', 48)->nullable();

            // Who read it. The recogniser is a second name and not a variant of the first: a scanned
            // page is opened by one thing and read by another.
            $table->string('reader', 24)->nullable();
            $table->string('reader_version', 16)->nullable();
            $table->string('recogniser', 64)->nullable();
            $table->string('recogniser_version', 64)->nullable();

            $table->unsignedInteger('pages')->nullable();
            $table->boolean('paged')->default(false);
            $table->unsignedInteger('characters')->default(0);
            $table->boolean('truncated')->default(false);

            // The words, and the only place they are kept for a legal document. In no ordinary
            // answer: they are searched here and quoted a passage at a time.
            $table->longText('text')->nullable();
            $table->char('text_sha256', 64)->nullable();
            $table->char('source_sha256', 64);
            $table->jsonb('flags')->default(DB::raw("'[]'::jsonb"));

            $table->string('suggested_classification', 32)->nullable();
            $table->string('classifier', 32)->nullable();
            $table->string('classifier_version', 16)->nullable();
            $table->decimal('classifier_confidence', 5, 4)->nullable();

            $table->timestampTz('text_discarded_at')->nullable();
            $table->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('read_at');

            $table->unique(['legal_document_id', 'version'], 'legal_document_extractions_one_per_version');
            $table->unique(['id', 'legal_entity_id'], 'legal_document_extractions_id_entity_unique');
            $table->index('legal_entity_id');
        });

        $this->belongsToADocument('legal_document_extractions');

        $this->check('legal_document_extractions', 'legal_document_extractions_words_came_out_or_did_not', "
            (state = 'extracted') = (text IS NOT NULL OR text_discarded_at IS NOT NULL)
        ");

        $this->check('legal_document_extractions', 'legal_document_extractions_a_suggestion_names_its_method', sprintf('
            suggested_classification IS NULL
            OR (suggested_classification IN (%s) AND classifier IS NOT NULL AND classifier_version IS NOT NULL)
        ', self::quoted(DocumentCategory::CATEGORIES)));

        // Search over what the documents say, in the way the other searched columns are indexed.
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX legal_document_extractions_text_trgm_index ON legal_document_extractions USING gin (text gin_trgm_ops)');

        foreach (['title', 'title_ar', 'reference'] as $column) {
            DB::statement(sprintf(
                'CREATE INDEX legal_documents_%1$s_trgm_index ON legal_documents USING gin (%1$s gin_trgm_ops)',
                $column,
            ));
        }

        // Asked whenever a stored file is deleted or cleared, by the hold trigger below.
        DB::statement('CREATE INDEX legal_documents_by_file ON legal_documents (ai_attachment_id) WHERE ai_attachment_id IS NOT NULL');

        $this->widenTheFactStore();

        Schema::create('legal_document_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_document_id');
            $table->unsignedBigInteger('legal_document_extraction_id');

            $table->string('clause', 32);
            $table->boolean('found');

            // Verbatim, with its place. Null together, on a row that says nothing was found.
            $table->text('quote')->nullable();
            $table->unsignedInteger('cited_page')->nullable();
            $table->unsignedInteger('cited_line')->nullable();
            $table->string('cited_section', 64)->nullable();

            // What the passage states in figures, where it states any. Read off the passage, never
            // worked out from it.
            $table->date('stated_on')->nullable();
            $table->unsignedInteger('stated_days')->nullable();

            $table->string('method', 32);
            $table->string('method_version', 16);

            $table->string('review_state', 16)->default('proposed');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            // The duty a person recorded from it, if they did.
            $table->unsignedBigInteger('legal_obligation_id')->nullable();

            $table->timestampTz('discarded_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'legal_document_findings_id_entity_unique');
            $table->index(['legal_document_id', 'clause'], 'legal_document_findings_by_clause');
            $table->index(['legal_entity_id', 'review_state'], 'legal_document_findings_by_review');
        });

        $this->belongsToADocument('legal_document_findings');
        $this->composite('legal_document_findings', 'legal_document_findings_extraction_foreign', 'legal_document_extraction_id', 'legal_document_extractions', 'CASCADE');
        $this->composite('legal_document_findings', 'legal_document_findings_obligation_foreign', 'legal_obligation_id', 'legal_obligations', 'SET NULL (legal_obligation_id)');

        $this->check('legal_document_findings', 'legal_document_findings_clause_known', sprintf(
            'clause IN (%s)', self::quoted(Clause::ALL),
        ));

        // A clause that was found quotes its passage and says where. One that was not has no words:
        // there is nowhere for an invented sentence to go.
        $this->check('legal_document_findings', 'legal_document_findings_quotes_or_says_it_found_nothing', '
            (found AND cited_line IS NOT NULL AND (quote IS NOT NULL OR discarded_at IS NOT NULL))
            OR (NOT found AND quote IS NULL AND cited_page IS NULL AND cited_line IS NULL
                AND cited_section IS NULL AND stated_on IS NULL AND stated_days IS NULL)
        ');

        $this->check('legal_document_findings', 'legal_document_findings_review_known', "
            review_state IN ('proposed', 'confirmed', 'rejected')
        ");

        $this->check('legal_document_findings', 'legal_document_findings_a_review_has_a_moment', "
            (review_state = 'proposed') = (reviewed_at IS NULL)
        ");

        // A duty comes only from a clause a person confirmed.
        $this->check('legal_document_findings', 'legal_document_findings_a_duty_rests_on_a_confirmed_clause', "
            legal_obligation_id IS NULL OR (found AND review_state = 'confirmed')
        ");

        $this->createLinks();
        $this->holdInTheDatabase();
        $this->letPeopleLeave();
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS legal_documents_hold_refuses_delete ON legal_documents;');
        DB::unprepared('DROP TRIGGER IF EXISTS ai_attachments_hold_keeps_the_bytes ON ai_attachments;');
        DB::unprepared('DROP TRIGGER IF EXISTS legal_document_extractions_hold_keeps_the_words ON legal_document_extractions;');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_documents_hold_refuses_delete();');
        DB::unprepared('DROP FUNCTION IF EXISTS ai_attachments_hold_keeps_the_bytes();');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_document_extractions_hold_keeps_the_words();');

        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT IF EXISTS legal_documents_hold_states_its_reason_and_moment');
        $this->check('legal_documents', 'legal_documents_hold_is_attributed', '
            legal_hold IS FALSE
            OR (legal_hold_by IS NOT NULL AND legal_hold_at IS NOT NULL AND legal_hold_reason IS NOT NULL)
        ');

        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT IF EXISTS legal_documents_verified_expiry_states_its_moment');
        $this->check('legal_documents', 'legal_documents_verified_expiry_is_attributed', "
            expiry_provenance <> 'verified'
            OR (expiry_verified_by IS NOT NULL AND expiry_verified_at IS NOT NULL)
        ");

        Schema::dropIfExists('legal_document_links');
        Schema::dropIfExists('legal_document_findings');

        DB::statement('DELETE FROM legal_entity_facts WHERE legal_document_id IS NOT NULL');

        foreach ([
            'legal_entity_facts_document_foreign', 'legal_entity_facts_extraction_foreign',
            'legal_entity_facts_a_document_value_cites_its_place', 'legal_entity_facts_dated_unless_read_off_paper',
            'legal_entity_facts_only_a_proposal_is_rejected',
        ] as $constraint) {
            DB::statement('ALTER TABLE legal_entity_facts DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('legal_entity_facts', function (Blueprint $table): void {
            $table->dropIndex('legal_entity_facts_by_document');
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn([
                'legal_document_id', 'legal_document_extraction_id', 'cited_page', 'cited_line',
                'cited_section', 'quote', 'rejected_at', 'rejection_reason',
            ]);
        });

        DB::statement('ALTER TABLE legal_entity_facts ALTER COLUMN effective_from SET NOT NULL');

        foreach (['title', 'title_ar', 'reference'] as $column) {
            DB::statement('DROP INDEX IF EXISTS legal_documents_'.$column.'_trgm_index');
        }

        DB::statement('DROP INDEX IF EXISTS legal_documents_by_file');

        Schema::dropIfExists('legal_document_extractions');
    }

    private function widenTheFactStore(): void
    {
        Schema::table('legal_entity_facts', function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->unsignedBigInteger('legal_document_extraction_id')->nullable();
            $table->unsignedInteger('cited_page')->nullable();
            $table->unsignedInteger('cited_line')->nullable();
            $table->string('cited_section', 64)->nullable();
            $table->text('quote')->nullable();

            // A proposal a person looked at and turned down. Kept, so that the next reading of the
            // same document does not put the same mistake in front of them again.
            $table->timestampTz('rejected_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();

            $table->index(['legal_document_id', 'fact_key'], 'legal_entity_facts_by_document');
        });

        DB::statement('ALTER TABLE legal_entity_facts ALTER COLUMN effective_from DROP NOT NULL');

        $this->composite('legal_entity_facts', 'legal_entity_facts_document_foreign', 'legal_document_id', 'legal_documents', 'CASCADE');
        $this->composite('legal_entity_facts', 'legal_entity_facts_extraction_foreign', 'legal_document_extraction_id', 'legal_document_extractions', 'CASCADE');

        $this->check('legal_entity_facts', 'legal_entity_facts_a_document_value_cites_its_place', '
            legal_document_id IS NULL
            OR (legal_document_extraction_id IS NOT NULL AND cited_line IS NOT NULL)
        ');

        $this->check('legal_entity_facts', 'legal_entity_facts_dated_unless_read_off_paper', '
            effective_from IS NOT NULL OR legal_document_id IS NOT NULL
        ');

        $this->check('legal_entity_facts', 'legal_entity_facts_only_a_proposal_is_rejected', "
            rejected_at IS NULL OR provenance = 'ai_proposed'
        ");
    }

    private function createLinks(): void
    {
        /*
         * One column per kind of record, with a CHECK that exactly one is set. A type-and-id pair
         * cannot carry a foreign key, and without one a link of one legal person could name a record
         * of another: each of these is pinned to the same legal person by the pair it references.
         */
        Schema::create('legal_document_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_document_id');

            foreach (array_keys(self::linked()) as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }

            $table->text('note')->nullable();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('linked_at');

            $table->index(['legal_document_id'], 'legal_document_links_by_document');
        });

        $this->belongsToADocument('legal_document_links');

        foreach (self::linked() as $column => $target) {
            $this->composite('legal_document_links', 'legal_document_links_'.$column.'_foreign', $column, $target, 'CASCADE');

            DB::statement(sprintf(
                'CREATE UNIQUE INDEX legal_document_links_once_%1$s ON legal_document_links (legal_document_id, %1$s) WHERE %1$s IS NOT NULL',
                $column,
            ));
            DB::statement(sprintf(
                'CREATE INDEX legal_document_links_by_%1$s ON legal_document_links (%1$s) WHERE %1$s IS NOT NULL',
                $column,
            ));
        }

        $this->check('legal_document_links', 'legal_document_links_names_one_record', sprintf(
            'num_nonnulls(%s) = 1', implode(', ', array_keys(self::linked())),
        ));
    }

    /** @return array<string, string> column => the table it points at */
    private static function linked(): array
    {
        return [
            'legal_obligation_id' => 'legal_obligations',
            'legal_correspondence_id' => 'legal_correspondence',
            'legal_case_id' => 'legal_cases',
            'legal_risk_id' => 'legal_risks',
            'legal_governance_act_id' => 'legal_governance_acts',
            'compliance_control_id' => 'compliance_controls',
            'legal_entity_registration_id' => 'legal_entity_registrations',
            'legal_entity_establishment_id' => 'legal_entity_establishments',
        ];
    }

    private function holdInTheDatabase(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION legal_documents_hold_refuses_delete() RETURNS trigger AS $$
            BEGIN
                IF OLD.legal_hold THEN
                    RAISE EXCEPTION 'legal_documents_hold_refuses_delete: document % is under a legal hold', OLD.id;
                END IF;

                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_documents_hold_refuses_delete
                BEFORE DELETE ON legal_documents
                FOR EACH ROW EXECUTE FUNCTION legal_documents_hold_refuses_delete();

            CREATE OR REPLACE FUNCTION ai_attachments_hold_keeps_the_bytes() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND (OLD.path IS NULL OR NEW.path IS NOT NULL) THEN
                    RETURN NEW;
                END IF;

                IF EXISTS (SELECT 1 FROM legal_documents d WHERE d.ai_attachment_id = OLD.id AND d.legal_hold) THEN
                    RAISE EXCEPTION 'ai_attachments_hold_keeps_the_bytes: file % belongs to a document under a legal hold', OLD.id;
                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER ai_attachments_hold_keeps_the_bytes
                BEFORE UPDATE OR DELETE ON ai_attachments
                FOR EACH ROW EXECUTE FUNCTION ai_attachments_hold_keeps_the_bytes();

            CREATE OR REPLACE FUNCTION legal_document_extractions_hold_keeps_the_words() RETURNS trigger AS $$
            BEGIN
                IF OLD.text IS NOT NULL AND NEW.text IS DISTINCT FROM OLD.text THEN
                    IF NEW.text IS NOT NULL THEN
                        RAISE EXCEPTION 'legal_document_extractions_hold_keeps_the_words: a reading is not rewritten, a new one is recorded';
                    END IF;

                    IF EXISTS (SELECT 1 FROM legal_documents d WHERE d.id = OLD.legal_document_id AND d.legal_hold) THEN
                        RAISE EXCEPTION 'legal_document_extractions_hold_keeps_the_words: document % is under a legal hold', OLD.legal_document_id;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_document_extractions_hold_keeps_the_words
                BEFORE UPDATE ON legal_document_extractions
                FOR EACH ROW EXECUTE FUNCTION legal_document_extractions_hold_keeps_the_words();
        SQL);
    }

    /**
     * Two constraints that made whoever placed a hold or checked a date impossible to remove.
     *
     * Each demanded a person beside a foreign key that empties when that person goes, so removing
     * them was refused by a table they had once written to. The moment and the reason stay required.
     */
    private function letPeopleLeave(): void
    {
        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT legal_documents_hold_is_attributed');
        $this->check('legal_documents', 'legal_documents_hold_states_its_reason_and_moment', "
            legal_hold IS FALSE
            OR (legal_hold_at IS NOT NULL AND btrim(coalesce(legal_hold_reason, '')) <> '')
        ");

        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT legal_documents_verified_expiry_is_attributed');
        $this->check('legal_documents', 'legal_documents_verified_expiry_states_its_moment', "
            expiry_provenance IS DISTINCT FROM 'verified' OR expiry_verified_at IS NOT NULL
        ");
    }

    private function belongsToADocument(string $table): void
    {
        $this->composite($table, $table.'_document_foreign', 'legal_document_id', 'legal_documents', 'CASCADE');
    }

    /** A foreign key that carries the legal person with it, so both ends belong to the same one. */
    private function composite(string $table, string $name, string $column, string $target, string $onDelete): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (%s, legal_entity_id) REFERENCES %s (id, legal_entity_id) ON DELETE %s',
            $table,
            $name,
            $column,
            $target,
            $onDelete,
        ));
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
