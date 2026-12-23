<?php

declare(strict_types=1);

use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Words;
use App\Models\LegalDocument;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The words contracts are drafted from, the drafts, and every version of both as it was written.
 *
 * A contract was in the product only once somebody had written it elsewhere. A template is made of
 * clauses the business wrote itself and somebody approved; a draft is made from one approved version of
 * it and from what is on record. No wording comes with the platform.
 *
 * A saved version is never changed: an approval names one by its hash. Three things may be added to it
 * once, and only where nothing stands: the paper that was made of it, the approval it was given, and
 * that its words were erased when their time was over.
 *
 * The paper of a draft stands in the archive as a draft, which is not a paper in use: nothing that asks
 * for a contract on file finds it.
 */
return new class extends Migration
{
    private const BEFORE = [LegalDocument::ACTIVE, LegalDocument::SUPERSEDED, LegalDocument::RETIRED];

    public function up(): void
    {
        Schema::create('legal_contract_texts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('contract_type', 24);
            $table->string('language', 4);
            $table->string('title', 255);
            $table->string('title_ar', 255);
            // What a draft was made from, and the entry of the contract it is for.
            $table->unsignedBigInteger('template_version_id')->nullable();
            $table->unsignedBigInteger('compliance_record_id')->nullable();
            // The last request that was made about it. What was approved is on the version.
            $table->foreignId('approval_id')->nullable()->constrained('approvals');
            // How it ended: with the signed contract on file, or put aside with a reason.
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_because', 500)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('signed_document_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'legal_contract_texts_id_entity_unique');
            $table->index(['legal_entity_id', 'kind', 'contract_type'], 'legal_contract_texts_by_kind');
            $table->index('compliance_record_id', 'legal_contract_texts_by_record');
            $table->index('signed_document_id', 'legal_contract_texts_by_signed_paper');
        });

        Schema::create('legal_contract_text_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_contract_text_id');
            $table->unsignedSmallInteger('version');
            $table->string('how', 16);
            $table->jsonb('clauses');
            // Which places were filled, with what, and where it came from.
            $table->jsonb('filled');
            $table->char('text_sha256', 64);
            $table->unsignedSmallInteger('open_places')->default(0);
            // Clauses in the words of a model that nobody has taken over yet.
            $table->unsignedSmallInteger('by_model')->default(0);
            $table->boolean('gives_an_amount')->default(false);
            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals');
            $table->timestampTz('erased_at')->nullable();
            $table->foreignId('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('written_at');

            $table->unique(['id', 'legal_entity_id'], 'legal_contract_text_versions_id_entity_unique');
            $table->unique(['legal_contract_text_id', 'version'], 'legal_contract_text_versions_once');
            $table->index('legal_entity_id', 'legal_contract_text_versions_by_entity');
            $table->index('legal_document_id', 'legal_contract_text_versions_by_paper');
            $table->foreign(['legal_contract_text_id', 'legal_entity_id'], 'legal_contract_text_versions_text_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_contract_texts')->cascadeOnDelete();
            $table->foreign(['legal_document_id', 'legal_entity_id'], 'legal_contract_text_versions_document_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents');
        });

        Schema::table('legal_contract_texts', function (Blueprint $table): void {
            $table->foreign(['template_version_id', 'legal_entity_id'], 'legal_contract_texts_template_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_contract_text_versions');
            $table->foreign(['signed_document_id', 'legal_entity_id'], 'legal_contract_texts_signed_paper_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents');
        });

        // An entry that is deleted leaves its drafts, and only its own number goes from them.
        DB::statement('
            ALTER TABLE legal_contract_texts ADD CONSTRAINT legal_contract_texts_record_foreign
                FOREIGN KEY (compliance_record_id, legal_entity_id) REFERENCES compliance_records (id, legal_entity_id)
                ON DELETE SET NULL (compliance_record_id)
        ');

        foreach ([
            'kind_known' => sprintf('kind IN (%s)', self::quoted(Words::KINDS)),
            'type_known' => sprintf('contract_type IN (%s)', self::quoted(Words::TYPES)),
            'language_known' => sprintf('language IN (%s)', self::quoted(Words::LANGUAGES)),
            'a_draft_has_a_template' => sprintf("(kind = '%s') = (template_version_id IS NOT NULL)", Words::DRAFT),
            'a_template_is_for_no_one_contract' => sprintf("kind = '%s' OR (compliance_record_id IS NULL AND signed_document_id IS NULL)", Words::DRAFT),
            'an_end_says_how' => '(ended_at IS NULL) = (ended_because IS NULL AND signed_document_id IS NULL)',
        ] as $name => $rule) {
            DB::statement(sprintf('ALTER TABLE legal_contract_texts ADD CONSTRAINT legal_contract_texts_%s CHECK (%s)', $name, $rule));
        }

        foreach ([
            'how_known' => sprintf('how IN (%s)', self::quoted(Words::HOW)),
            'has_clauses' => "jsonb_typeof(clauses) = 'array' AND (jsonb_array_length(clauses) > 0) = (erased_at IS NULL)",
            'filled_is_a_list' => "jsonb_typeof(filled) = 'array'",
        ] as $name => $rule) {
            DB::statement(sprintf('ALTER TABLE legal_contract_text_versions ADD CONSTRAINT legal_contract_text_versions_%s CHECK (%s)', $name, $rule));
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION legal_contract_text_versions_stay_as_written() RETURNS trigger AS $$
            BEGIN
                IF ROW(NEW.legal_entity_id, NEW.legal_contract_text_id, NEW.version, NEW.how, NEW.text_sha256,
                       NEW.open_places, NEW.by_model, NEW.gives_an_amount, NEW.written_at)
                   IS DISTINCT FROM
                   ROW(OLD.legal_entity_id, OLD.legal_contract_text_id, OLD.version, OLD.how, OLD.text_sha256,
                       OLD.open_places, OLD.by_model, OLD.gives_an_amount, OLD.written_at)
                   OR (OLD.legal_document_id IS NOT NULL AND NEW.legal_document_id IS DISTINCT FROM OLD.legal_document_id)
                   OR (OLD.approval_id IS NOT NULL AND NEW.approval_id IS DISTINCT FROM OLD.approval_id)
                   OR (OLD.erased_at IS NOT NULL AND NEW.erased_at IS DISTINCT FROM OLD.erased_at)
                   -- The words go only when they are erased, and then all of them.
                   OR (ROW(NEW.clauses, NEW.filled) IS DISTINCT FROM ROW(OLD.clauses, OLD.filled)
                       AND NOT (OLD.erased_at IS NULL AND NEW.erased_at IS NOT NULL AND NEW.clauses = '[]'::jsonb AND NEW.filled = '[]'::jsonb))
                THEN
                    RAISE EXCEPTION 'a saved version of a contract stays as it was written; a change is a new version'
                        USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_contract_text_versions_stay_as_written
                BEFORE UPDATE ON legal_contract_text_versions
                FOR EACH ROW EXECUTE FUNCTION legal_contract_text_versions_stay_as_written();
        SQL);

        // Two people who begin at the same moment do not leave a contract with two drafts.
        DB::statement('CREATE UNIQUE INDEX legal_contract_texts_one_open_draft ON legal_contract_texts (compliance_record_id) WHERE ended_at IS NULL');

        foreach (['title', 'title_ar'] as $column) {
            DB::statement(sprintf('CREATE INDEX legal_contract_texts_%1$s_trgm_index ON legal_contract_texts USING gin (%1$s gin_trgm_ops)', $column));
        }

        self::states(LegalDocument::STATES);
    }

    public function down(): void
    {
        Schema::table('legal_contract_texts', function (Blueprint $table): void {
            $table->dropForeign('legal_contract_texts_template_foreign');
            $table->dropForeign('legal_contract_texts_signed_paper_foreign');
        });
        Schema::dropIfExists('legal_contract_text_versions');
        Schema::dropIfExists('legal_contract_texts');
        DB::unprepared('DROP FUNCTION IF EXISTS legal_contract_text_versions_stay_as_written();');

        // Without the drafts these papers are nothing anybody could go on with.
        DB::table('legal_documents')->where('state', LegalDocument::DRAFT)->update(['state' => LegalDocument::RETIRED]);
        self::states(self::BEFORE);
    }

    /** @param  list<string>  $states */
    private static function states(array $states): void
    {
        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT IF EXISTS legal_documents_state_known');
        DB::statement(sprintf('ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_state_known CHECK (state IN (%s))', self::quoted($states)));
    }

    /** @param  list<string>  $words */
    private static function quoted(array $words): string
    {
        return implode(', ', array_map(static fn (string $word): string => "'".$word."'", $words));
    }
};
