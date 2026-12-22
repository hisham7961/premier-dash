<?php

declare(strict_types=1);

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\LegalFactKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who is related to whom, what they agreed between them, and what lets two sides be read together.
 *
 * Every row belongs to one legal entity and says what that entity's own people recorded. Nothing
 * here joins two entities except a relationship, and a relationship is an approval somebody may
 * take back: each read asks for it again, so revoking it stops the reading and not the next save.
 *
 * Nothing is ever written to a ledger. A share, an interest figure or a price tested here is worked
 * out beside the books and leaves them as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('related_parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();

            /** Its name in law, as whoever recorded it read it on a document. */
            $table->string('name', 240);

            /** The counterparty in the books: the commercial partner of one Odoo account. */
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();

            /** One of the owner's own entities, where it is one. Shown only to somebody who holds both. */
            $table->foreignId('counterparty_legal_entity_id')->nullable()->constrained('legal_entities')->restrictOnDelete();
            $table->string('basis', 32);
            $table->string('basis_note', 500)->nullable();
            $table->foreignId('legal_document_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $this->provenance($table);

            $table->index(['legal_entity_id', 'partner_id'], 'related_parties_by_partner');
            $table->index('partner_id');
            $table->index('counterparty_legal_entity_id');
        });

        $this->known('related_parties', 'basis', CrossBorderVocabulary::RELATED_PARTY_BASES);
        $this->dated('related_parties');
        $this->check('related_parties', 'related_parties_are_somebody_else', <<<'SQL'
            counterparty_legal_entity_id IS NULL OR counterparty_legal_entity_id <> legal_entity_id
        SQL);

        /*
         * What a reduced rate turns on about the other side: where it is resident for tax, and
         * whether the income is really its own. Kept as dated statements, because both are proved
         * by papers that run out.
         */
        Schema::create('related_party_facts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('related_party_id')->constrained('related_parties')->cascadeOnDelete();
            $table->string('kind', 32);
            $table->char('country_code', 2)->nullable();
            $table->boolean('holds')->nullable();
            $table->foreignId('legal_document_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $this->provenance($table);

            $table->index(['related_party_id', 'kind'], 'related_party_facts_by_kind');
            $table->index('legal_entity_id');
        });

        $this->known('related_party_facts', 'kind', CrossBorderVocabulary::PARTY_FACTS);
        $this->dated('related_party_facts');
        $this->check('related_party_facts', 'related_party_facts_say_one_thing', <<<'SQL'
            (kind = 'tax_residency' AND country_code ~ '^[A-Z]{2}$' AND holds IS NULL)
            OR (kind = 'beneficial_owner' AND holds IS NOT NULL AND country_code IS NULL)
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE related_party_facts ADD CONSTRAINT related_party_facts_one_at_a_time
            EXCLUDE USING gist (related_party_id WITH =, kind WITH =, daterange(effective_from, effective_to, '[]') WITH &&)
            WHERE (superseded_by_id IS NULL AND provenance <> 'ai_proposed')
        SQL);

        Schema::create('intercompany_relationships', function (Blueprint $table): void {
            $table->id();

            // The lower id first, so that one pair is one row whichever side asked.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('counterparty_legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('state', 16)->default(CrossBorderVocabulary::RELATIONSHIP_REQUESTED);

            /** What may be read together and why, in the words that were approved. */
            $table->string('purpose', 500);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revoked_because', 500)->nullable();
            $table->timestamps();

            $table->index('counterparty_legal_entity_id');
        });

        $this->known('intercompany_relationships', 'state', CrossBorderVocabulary::RELATIONSHIP_STATES);
        $this->check('intercompany_relationships', 'intercompany_relationships_lower_first', 'legal_entity_id < counterparty_legal_entity_id');
        $this->check('intercompany_relationships', 'intercompany_relationships_approved_by_an_approval', <<<'SQL'
            state <> 'in_force' OR (approval_id IS NOT NULL AND approved_at IS NOT NULL AND revoked_at IS NULL)
        SQL);
        $this->check('intercompany_relationships', 'intercompany_relationships_revoked_for_a_reason', <<<'SQL'
            (state = 'revoked') = (revoked_at IS NOT NULL) AND (revoked_at IS NULL OR revoked_because IS NOT NULL)
        SQL);
        DB::statement("CREATE UNIQUE INDEX intercompany_relationships_one_standing
            ON intercompany_relationships (legal_entity_id, counterparty_legal_entity_id)
            WHERE state <> 'revoked'");

        /*
         * Two documents, one on each side, that a person says are the same transaction. The pairing
         * the platform works out from numbers and dates is never stored: only what somebody decided.
         */
        Schema::create('intercompany_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('intercompany_relationship_id')->constrained('intercompany_relationships')->restrictOnDelete();

            // The document of the relationship's first entity, and the other entity's.
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('counterparty_invoice_id')->nullable()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->cascadeOnDelete();
            $table->foreignId('counterparty_payment_id')->nullable()->constrained('payments')->cascadeOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('intercompany_relationship_id');
            $table->index('legal_entity_id');
            $table->unique('invoice_id', 'intercompany_links_invoice_once');
            $table->unique('counterparty_invoice_id', 'intercompany_links_counterparty_invoice_once');
            $table->unique('payment_id', 'intercompany_links_payment_once');
            $table->unique('counterparty_payment_id', 'intercompany_links_counterparty_payment_once');
        });

        $this->check('intercompany_links', 'intercompany_links_pair_two_of_a_kind', <<<'SQL'
            (invoice_id IS NOT NULL AND counterparty_invoice_id IS NOT NULL AND payment_id IS NULL AND counterparty_payment_id IS NULL)
            OR (payment_id IS NOT NULL AND counterparty_payment_id IS NOT NULL AND invoice_id IS NULL AND counterparty_invoice_id IS NULL)
        SQL);

        Schema::create('intercompany_arrangements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('related_party_id')->nullable()->constrained('related_parties')->restrictOnDelete();
            $table->string('kind', 24);

            /** Which side this entity is on: the one that gives and is paid, or the one that receives and pays. */
            $table->string('our_side', 16);
            $table->string('title', 200);

            /** The service rendered, the property licensed, or the cost shared. */
            $table->text('covers')->nullable();
            $table->char('currency_code', 3);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            // ── A loan ──
            $table->decimal('principal', 24, 6)->nullable();
            $table->decimal('annual_rate_percent', 9, 4)->nullable();
            $table->string('day_count', 16)->nullable();

            // ── A shared cost ──
            $table->string('allocation_basis', 16)->nullable();

            // ── A management fee or a royalty ──
            $table->string('price_basis', 24)->nullable();
            $table->decimal('price_rate_percent', 9, 4)->nullable();

            // ── A dividend ──
            $table->date('declared_on')->nullable();
            $table->date('payable_on')->nullable();
            $table->decimal('gross_amount', 24, 6)->nullable();

            /** The shareholding the rate depends on, read through its own permission and never copied. */
            $table->foreignId('shareholding_fact_id')->nullable()->constrained('legal_entity_facts')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'kind'], 'intercompany_arrangements_by_kind');
            $table->index('related_party_id');
            $table->index('shareholding_fact_id');
        });

        $this->known('intercompany_arrangements', 'kind', CrossBorderVocabulary::ARRANGEMENT_KINDS);
        $this->known('intercompany_arrangements', 'our_side', CrossBorderVocabulary::SIDES);
        $this->known('intercompany_arrangements', 'day_count', CrossBorderVocabulary::DAY_COUNTS, true);
        $this->known('intercompany_arrangements', 'allocation_basis', CrossBorderVocabulary::ALLOCATION_BASES, true);
        $this->known('intercompany_arrangements', 'price_basis', CrossBorderVocabulary::PRICE_BASES, true);
        $this->check('intercompany_arrangements', 'intercompany_arrangements_period_ordered', 'effective_to IS NULL OR effective_to >= effective_from');
        $this->check('intercompany_arrangements', 'intercompany_arrangements_currency_is_a_code', "currency_code ~ '^[A-Z]{3}$'");
        $this->check('intercompany_arrangements', 'intercompany_arrangements_with_somebody', "kind = 'shared_expense' OR related_party_id IS NOT NULL");
        $this->check('intercompany_arrangements', 'intercompany_arrangements_state_their_terms', <<<'SQL'
            (kind = 'loan' AND principal > 0 AND annual_rate_percent >= 0 AND day_count IS NOT NULL)
            OR (kind = 'shared_expense' AND allocation_basis IS NOT NULL)
            OR (kind IN ('management_fee', 'royalty') AND price_basis IS NOT NULL AND covers IS NOT NULL
                AND (price_basis = 'fixed') = (price_rate_percent IS NULL))
            OR (kind = 'dividend' AND declared_on IS NOT NULL AND gross_amount > 0
                AND (payable_on IS NULL OR payable_on >= declared_on))
        SQL);

        /** What happened under it, in order: money lent and repaid, a cost to share, a fee charged. */
        Schema::create('intercompany_arrangement_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('intercompany_arrangement_id')->constrained('intercompany_arrangements')->cascadeOnDelete();
            $table->string('kind', 24);
            $table->date('entry_on');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('amount', 24, 6);
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['intercompany_arrangement_id', 'entry_on'], 'intercompany_arrangement_entries_in_order');
            $table->index('legal_entity_id');
        });

        $this->known('intercompany_arrangement_entries', 'kind', CrossBorderVocabulary::ENTRY_KINDS);
        $this->check('intercompany_arrangement_entries', 'intercompany_arrangement_entries_are_amounts', 'amount > 0');
        $this->check('intercompany_arrangement_entries', 'intercompany_arrangement_entries_period_ordered', <<<'SQL'
            (period_from IS NULL) = (period_to IS NULL) AND (period_from IS NULL OR period_to >= period_from)
        SQL);

        /** Who shares a cost, and how much of the basis is theirs in that period. */
        Schema::create('intercompany_allocation_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('intercompany_arrangement_entry_id')
                ->constrained('intercompany_arrangement_entries', indexName: 'intercompany_allocation_shares_entry_foreign')->cascadeOnDelete();

            /** Empty is this entity itself. */
            $table->foreignId('related_party_id')->nullable()->constrained('related_parties')->restrictOnDelete();
            $table->decimal('quantity', 24, 6);
            $table->timestamps();

            $table->index('intercompany_arrangement_entry_id', 'intercompany_allocation_shares_by_entry');
            $table->index('legal_entity_id');
            $table->index('related_party_id');
        });

        $this->check('intercompany_allocation_shares', 'intercompany_allocation_shares_are_counted', 'quantity >= 0');

        Schema::create('intercompany_arrangement_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('intercompany_arrangement_id')
                ->constrained('intercompany_arrangements', indexName: 'intercompany_arrangement_evidence_arrangement_foreign')->cascadeOnDelete();
            $table->string('purpose', 24);

            /** Whose paper it is. The other side's is read only while the relationship stands. */
            $table->string('side', 16);
            $table->foreignId('legal_document_id')->nullable()->constrained('legal_documents')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('intercompany_arrangement_id', 'intercompany_arrangement_evidence_by_arrangement');
            $table->index('legal_entity_id');
            $table->index('legal_document_id');
            $table->index('invoice_id');
            $table->index('payment_id');
        });

        $this->known('intercompany_arrangement_evidence', 'purpose', CrossBorderVocabulary::EVIDENCE_PURPOSES);
        $this->known('intercompany_arrangement_evidence', 'side', CrossBorderVocabulary::EVIDENCE_SIDES);
        $this->check('intercompany_arrangement_evidence', 'intercompany_arrangement_evidence_is_one_thing', <<<'SQL'
            (legal_document_id IS NOT NULL)::int + (invoice_id IS NOT NULL)::int + (payment_id IS NOT NULL)::int = 1
        SQL);

        Schema::create('transfer_pricing_workpapers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('related_party_id')->constrained('related_parties')->restrictOnDelete();
            $table->foreignId('intercompany_arrangement_id')->nullable()
                ->constrained('intercompany_arrangements')->restrictOnDelete();
            $table->string('category', 24);
            $table->date('period_from');
            $table->date('period_to');
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('state', 16)->default(CrossBorderVocabulary::WORKPAPER_DRAFT);

            // ── The argument ──
            $table->string('method', 40)->nullable();
            $table->text('method_reason')->nullable();
            $table->string('tested_party', 16)->nullable();
            $table->text('benchmark_source')->nullable();
            $table->foreignId('benchmark_document_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $table->string('range_unit', 16)->nullable();
            $table->decimal('range_low', 24, 6)->nullable();
            $table->decimal('range_high', 24, 6)->nullable();
            $table->decimal('tested_result', 24, 6)->nullable();
            $table->text('conclusion')->nullable();

            /** The transactions as they stood when it was drawn up. Read from the books, never written to them. */
            $table->jsonb('tested_transactions');
            $table->jsonb('rule_version_ids');

            $table->foreignId('supersedes_id')->nullable()->constrained('transfer_pricing_workpapers')->nullOnDelete();
            $table->foreignId('drafted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'period_from'], 'transfer_pricing_workpapers_by_period');
            $table->index('related_party_id');
            $table->index('intercompany_arrangement_id');
            $table->index('supersedes_id');
        });

        $this->known('transfer_pricing_workpapers', 'category', CrossBorderVocabulary::WORKPAPER_CATEGORIES);
        $this->known('transfer_pricing_workpapers', 'state', CrossBorderVocabulary::WORKPAPER_STATES);
        $this->known('transfer_pricing_workpapers', 'method', CrossBorderVocabulary::PRICING_METHODS, true);
        $this->known('transfer_pricing_workpapers', 'tested_party', CrossBorderVocabulary::EVIDENCE_SIDES, true);
        $this->check('transfer_pricing_workpapers', 'transfer_pricing_workpapers_period_ordered', 'period_to >= period_from');
        $this->check('transfer_pricing_workpapers', 'transfer_pricing_workpapers_range_is_a_range', <<<'SQL'
            (range_low IS NULL) = (range_high IS NULL) AND (range_low IS NULL OR (range_high >= range_low AND range_unit IS NOT NULL))
        SQL);
        $this->check('transfer_pricing_workpapers', 'transfer_pricing_workpapers_approved_with_its_rules', <<<'SQL'
            state = 'draft' OR (approval_id IS NOT NULL AND approved_at IS NOT NULL AND jsonb_array_length(rule_version_ids) > 0)
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_an_approved_workpaper_is_kept() RETURNS trigger AS $$
            BEGIN
                IF OLD.state <> 'draft' THEN
                    RAISE EXCEPTION 'an approved workpaper is superseded and never rewritten';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER transfer_pricing_workpapers_are_kept
            BEFORE UPDATE OF category, period_from, period_to, method, method_reason, tested_party, benchmark_source,
                range_unit, range_low, range_high, tested_result, conclusion, tested_transactions, rule_version_ids
            ON transfer_pricing_workpapers
            FOR EACH ROW EXECUTE FUNCTION premier_an_approved_workpaper_is_kept()
        SQL);
    }

    public function down(): void
    {
        foreach ([
            'transfer_pricing_workpapers', 'intercompany_arrangement_evidence', 'intercompany_allocation_shares',
            'intercompany_arrangement_entries', 'intercompany_arrangements', 'intercompany_links',
            'intercompany_relationships', 'related_party_facts', 'related_parties',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP FUNCTION IF EXISTS premier_an_approved_workpaper_is_kept()');
    }

    private function provenance(Blueprint $table): void
    {
        $table->string('provenance', 16);
        $table->decimal('confidence', 5, 4)->nullable();
        $table->text('source_note')->nullable();
        $table->date('effective_from');
        $table->date('effective_to')->nullable();
        $table->timestampTz('recorded_at');
        $table->foreignId('superseded_by_id')->nullable()->constrained($table->getTable())->nullOnDelete();
        $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampTz('verified_at')->nullable();
        $table->timestamps();
    }

    private function dated(string $table): void
    {
        $this->known($table, 'provenance', LegalFactKey::PROVENANCES);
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
