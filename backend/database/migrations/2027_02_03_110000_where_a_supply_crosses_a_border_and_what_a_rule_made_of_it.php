<?php

declare(strict_types=1);

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\LegalFactKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where each part of a supply happens, what a business has on the ground abroad, and the answers
 * approved rules gave about both.
 *
 * The books know who the customer is and nothing about where the goods went, so the facts a border
 * question turns on are recorded here by people, dated, and kept apart from the mirrored document
 * they are about. A country nobody recorded stays empty: it is never filled from the seller's own.
 */
return new class extends Migration
{
    /** The four ways a fact came to be recorded, shared with the entity's own facts. */
    private const PROVENANCES = LegalFactKey::PROVENANCES;

    public function up(): void
    {
        // For a constraint over an equality and a period together. Already there where the tax
        // ledgers have been migrated.
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('supply_classifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();

            /** The mirrored row it is about, which already belongs to one Odoo account. */
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('kind', 32);

            /** Why it is that, in words a reviewer can check. */
            $table->text('basis');
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->foreignId('legal_document_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $this->provenance($table, 'supply_classifications');

            $table->index(['legal_entity_id', 'product_id'], 'supply_classifications_by_product');
            $table->index('product_id');
        });

        $this->known('supply_classifications', 'kind', CrossBorderVocabulary::SUPPLY_KINDS);
        $this->dated('supply_classifications');

        // One classification of one product on any day. What it replaced, and what a model only
        // suggested, stay beside it.
        DB::statement(<<<'SQL'
            ALTER TABLE supply_classifications ADD CONSTRAINT supply_classifications_one_at_a_time
            EXCLUDE USING gist (legal_entity_id WITH =, product_id WITH =, daterange(effective_from, effective_to, '[]') WITH &&)
            WHERE (superseded_by_id IS NULL AND provenance <> 'ai_proposed')
        SQL);

        Schema::create('cross_border_facts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('record_kind', 16)->default(CrossBorderVocabulary::SUPPLY);

            // One mirrored document, or a class of them somebody named. Never both, never neither.
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->string('transaction_class', 160)->nullable();

            // ── What the question turns on, one column each. Empty is unknown. ──
            $table->string('supply_kind', 32)->nullable();
            $table->char('supplier_country', 2)->nullable();
            $table->char('customer_country', 2)->nullable();
            $table->char('storage_country', 2)->nullable();
            $table->char('dispatch_country', 2)->nullable();
            $table->char('destination_country', 2)->nullable();

            /** As stated on the document or in a ruling. The platform's own answer comes from the rules. */
            $table->char('place_of_supply_country', 2)->nullable();
            $table->boolean('customer_is_a_business')->nullable();
            $table->string('data_category', 24)->nullable();

            /** Read from the countries above when the row is written. Nobody types it. */
            $table->string('direction', 32)->default(CrossBorderVocabulary::UNDETERMINED_DIRECTION);
            $this->provenance($table, 'cross_border_facts');

            $table->index(['legal_entity_id', 'direction']);
            $table->index('invoice_id');
        });

        // The same thing as the third kind of supply, so that the two can never disagree.
        DB::statement("ALTER TABLE cross_border_facts ADD COLUMN is_digital_service boolean
            GENERATED ALWAYS AS (supply_kind = 'electronically_supplied') STORED");

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX cross_border_facts_one_per_document ON cross_border_facts (legal_entity_id, invoice_id)
            WHERE invoice_id IS NOT NULL AND superseded_by_id IS NULL AND provenance <> 'ai_proposed'
        SQL);

        $this->known('cross_border_facts', 'record_kind', CrossBorderVocabulary::RECORD_KINDS);
        $this->known('cross_border_facts', 'supply_kind', CrossBorderVocabulary::SUPPLY_KINDS, true);
        $this->known('cross_border_facts', 'data_category', CrossBorderVocabulary::DATA_CATEGORIES, true);
        $this->known('cross_border_facts', 'direction', CrossBorderVocabulary::DIRECTIONS);
        $this->dated('cross_border_facts');
        $this->check('cross_border_facts', 'cross_border_facts_about_one_thing', <<<'SQL'
            (invoice_id IS NULL) <> (transaction_class IS NULL)
        SQL);
        $this->check('cross_border_facts', 'cross_border_facts_data_or_supply', <<<'SQL'
            (record_kind = 'supply' AND data_category IS NULL)
            OR (record_kind = 'data_transfer' AND supply_kind IS NULL AND invoice_id IS NULL)
        SQL);

        foreach (['supplier', 'customer', 'storage', 'dispatch', 'destination', 'place_of_supply'] as $place) {
            $this->check('cross_border_facts', "cross_border_facts_{$place}_is_a_code", "{$place}_country ~ '^[A-Z]{2}$'");
        }

        Schema::create('cross_border_presences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->foreignId('legal_entity_establishment_id')->nullable()
                ->constrained('legal_entity_establishments')->nullOnDelete();
            $table->string('kind', 24);
            $table->string('description', 200)->nullable();
            $table->boolean('has_premises')->nullable();
            $table->unsignedInteger('personnel_count')->nullable();

            /** Days in the twelve months before the record's own date. */
            $table->unsignedSmallInteger('days_present')->nullable();
            $table->boolean('agent_concludes_contracts')->nullable();
            $this->provenance($table, 'cross_border_presences');

            $table->index(['legal_entity_id', 'jurisdiction_id'], 'cross_border_presences_by_country');
            $table->index('jurisdiction_id');
            $table->index('legal_entity_establishment_id');
        });

        $this->known('cross_border_presences', 'kind', CrossBorderVocabulary::PRESENCE_KINDS);
        $this->dated('cross_border_presences');
        $this->check('cross_border_presences', 'cross_border_presences_days_of_one_year', 'days_present IS NULL OR days_present <= 366');

        Schema::create('cross_border_determinations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('question', 32);
            $table->string('subject_type', 24);
            $table->unsignedBigInteger('subject_id');

            /** The country the answer names, or the country the question was about. */
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->string('status', 24);
            $table->string('outcome', 40)->nullable();

            /** Everything the rules said, why it is not settled, and what it was read from. */
            $table->jsonb('result');

            /** The inputs exactly as they were put, so that the same question can be asked again. */
            $table->jsonb('case_put');
            $table->jsonb('rule_version_ids');
            $table->unsignedBigInteger('treaty_version_id')->nullable();
            $table->date('as_of');
            $table->string('engine_version', 16);
            $table->char('fingerprint', 64);

            /** The permission whose holder has to settle what is not settled. */
            $table->string('reviewer_permission', 64)->nullable();

            $table->foreignId('superseded_by_id')->nullable()->constrained('cross_border_determinations')->nullOnDelete();
            $table->foreignId('determined_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('determined_at');

            // ── What a qualified person concluded, where the question is one only they may answer ──
            $table->string('conclusion', 24)->nullable();
            $table->text('conclusion_note')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('concluded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('concluded_at')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'question', 'status'], 'cross_border_determinations_by_question');
            $table->index(['subject_type', 'subject_id'], 'cross_border_determinations_by_subject');
            $table->index('jurisdiction_id');
            $table->index('treaty_version_id');
        });

        $this->known('cross_border_determinations', 'question', CrossBorderVocabulary::DETERMINED_QUESTIONS);
        $this->known('cross_border_determinations', 'subject_type', CrossBorderVocabulary::DETERMINED_SUBJECTS);
        $this->known('cross_border_determinations', 'status', CrossBorderVocabulary::STATUSES);
        $this->known('cross_border_determinations', 'conclusion', CrossBorderVocabulary::CONCLUSIONS, true);
        $this->check('cross_border_determinations', 'cross_border_determinations_open_names_a_reviewer', <<<'SQL'
            status = 'determined' OR reviewer_permission IS NOT NULL
        SQL);
        $this->check('cross_border_determinations', 'cross_border_determinations_conclusion_is_approved', <<<'SQL'
            conclusion IS NULL OR (approval_id IS NOT NULL AND concluded_at IS NOT NULL AND conclusion_note IS NOT NULL)
        SQL);

        // One standing answer to one question about one thing.
        DB::statement('CREATE UNIQUE INDEX cross_border_determinations_one_standing
            ON cross_border_determinations (legal_entity_id, question, subject_type, subject_id)
            WHERE superseded_by_id IS NULL');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_a_determination_is_not_rewritten() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'a determination is superseded and never rewritten';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER cross_border_determinations_are_kept
            BEFORE UPDATE OF question, subject_type, subject_id, jurisdiction_id, status, outcome, result,
                case_put, rule_version_ids, treaty_version_id, as_of, engine_version, fingerprint
            ON cross_border_determinations
            FOR EACH ROW EXECUTE FUNCTION premier_a_determination_is_not_rewritten()
        SQL);
    }

    public function down(): void
    {
        foreach (['cross_border_determinations', 'cross_border_presences', 'cross_border_facts', 'supply_classifications'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP FUNCTION IF EXISTS premier_a_determination_is_not_rewritten()');
    }

    /** Who says so, from when to when, and what replaced it. */
    private function provenance(Blueprint $table, string $name): void
    {
        $table->string('provenance', 16);
        $table->decimal('confidence', 5, 4)->nullable();
        $table->text('source_note')->nullable();
        $table->date('effective_from');
        $table->date('effective_to')->nullable();
        $table->timestampTz('recorded_at');
        $table->foreignId('superseded_by_id')->nullable()->constrained($name)->nullOnDelete();
        $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampTz('verified_at')->nullable();
        $table->timestamps();
    }

    private function dated(string $table): void
    {
        $this->known($table, 'provenance', self::PROVENANCES);
        $this->check($table, "{$table}_period_ordered", 'effective_to IS NULL OR effective_to >= effective_from');
        $this->check($table, "{$table}_verified_on_a_date", "provenance <> 'verified' OR verified_at IS NOT NULL");
        $this->check($table, "{$table}_confidence_is_a_proposals", <<<'SQL'
            confidence IS NULL OR (provenance = 'ai_proposed' AND confidence BETWEEN 0 AND 1)
        SQL);
    }

    /** @param  list<string>  $values */
    private function known(string $table, string $column, array $values, bool $orNothing = false): void
    {
        $quoted = implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));

        $this->check($table, "{$table}_{$column}_known", ($orNothing ? "{$column} IS NULL OR " : '')."{$column} IN ({$quoted})");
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
