<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_terms', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // The version of the contract, the reading of it, and the place of the passage in that reading. Its words stay there.
            $table->unsignedBigInteger('legal_document_id');
            $table->unsignedBigInteger('legal_document_extraction_id');
            $table->unsignedInteger('passage_at');
            $table->unsignedSmallInteger('passage_long');
            $table->char('passage_sha256', 64);
            $table->unsignedInteger('cited_line');
            $table->unsignedInteger('cited_page')->nullable();
            $table->string('cited_section', 64)->nullable();
            // One clause read twice is one term.
            $table->char('clause_key', 64);
            $table->string('kind', 16);
            // With whom: a supplier, one that only the books know (`odoo:1:77`), a source (a store, a payment company), or a name.
            $table->unsignedBigInteger('fabric_entity_id')->nullable();
            $table->string('thing', 8)->default('supplier');
            $table->string('supplier_key', 60)->nullable();
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->string('service_key', 190)->nullable();
            $table->string('partner', 200)->nullable();
            $table->string('owes', 4)->nullable();
            $table->jsonb('body');
            $table->date('holds_from')->nullable();
            $table->date('holds_to')->nullable();
            $table->unsignedSmallInteger('notice_days')->nullable();
            // So many days after the days it is counted over somebody may still ask for what follows from it.
            $table->unsignedSmallInteger('claim_days')->nullable();
            $table->string('state', 8)->default('draft');
            $table->string('read_how', 6);
            $table->foreignId('read_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('read_at', 6)->useCurrent();
            // Everybody who wrote any of it: none of them verifies it.
            $table->jsonb('writers');
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('changed_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('verified_at', 6)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();

            $table->unique(['id', 'legal_entity_id'], 'enterprise_terms_whose');
            $table->unique(['legal_document_id', 'clause_key'], 'enterprise_terms_one_clause');
            $table->foreign(['legal_document_id', 'legal_entity_id'], 'enterprise_terms_paper')->references(['id', 'legal_entity_id'])->on('legal_documents')->restrictOnDelete();
            $table->foreign(['legal_document_extraction_id', 'legal_entity_id'], 'enterprise_terms_reading')->references(['id', 'legal_entity_id'])->on('legal_document_extractions')->restrictOnDelete();
            $table->foreign(['fabric_entity_id', 'legal_entity_id', 'thing'], 'enterprise_terms_supplier')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'enterprise_terms_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['legal_entity_id', 'state', 'kind']);
            $table->index(['legal_document_id', 'legal_entity_id']);
            $table->index(['legal_document_extraction_id', 'legal_entity_id']);
            $table->index(['fabric_entity_id', 'legal_entity_id', 'thing']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            array_map($table->index(...), ['read_by', 'changed_by', 'approval_id', 'verified_by', 'ended_by']);
        });
        Schema::table('enterprise_terms', static function (Blueprint $table): void {
            $table->foreign(['replaces_id', 'legal_entity_id'], 'enterprise_terms_replaces')->references(['id', 'legal_entity_id'])->on('enterprise_terms')->restrictOnDelete();
            $table->index(['replaces_id', 'legal_entity_id']);
        });
        DB::statement("ALTER TABLE enterprise_terms
            ADD CONSTRAINT enterprise_terms_kind_known CHECK (kind IN ('exclusive', 'price_list', 'rebate', 'least_quantity', 'commission', 'bonus', 'payment', 'delivery', 'service_level', 'credit', 'fee') AND thing = 'supplier'),
            ADD CONSTRAINT enterprise_terms_state_known CHECK (state IN ('draft', 'dropped', 'verified', 'replaced', 'ended')),
            ADD CONSTRAINT enterprise_terms_read_how_known CHECK (read_how IN ('rules', 'model', 'person')),
            ADD CONSTRAINT enterprise_terms_owes_known CHECK (owes IN ('they', 'we')),
            ADD CONSTRAINT enterprise_terms_days_follow CHECK (holds_to IS NULL OR (holds_from IS NOT NULL AND holds_to >= holds_from)),
            ADD CONSTRAINT enterprise_terms_with_one CHECK (num_nonnulls(fabric_entity_id, supplier_key, connect_source_id) <= 1 AND (supplier_key IS NULL OR supplier_key ~ '^odoo:[1-9][0-9]*:[1-9][0-9]*$') AND (service_key IS NULL OR connect_source_id IS NOT NULL)),
            ADD CONSTRAINT enterprise_terms_has_a_body CHECK (jsonb_typeof(body) = 'object' AND jsonb_typeof(writers) = 'array'),
            ADD CONSTRAINT enterprise_terms_whole_before_it_counts CHECK (state IN ('draft', 'dropped') OR (holds_from IS NOT NULL AND owes IS NOT NULL AND num_nonnulls(fabric_entity_id, supplier_key, connect_source_id, partner) > 0 AND verified_by IS NOT NULL AND verified_at IS NOT NULL)),
            ADD CONSTRAINT enterprise_terms_two_people CHECK (verified_by IS NULL OR NOT (writers @> to_jsonb(verified_by))),
            ADD CONSTRAINT enterprise_terms_ended_by_somebody CHECK ((state = 'ended') <= (ended_by IS NOT NULL AND ended_at IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX enterprise_terms_replaced_once ON enterprise_terms (replaces_id) WHERE replaces_id IS NOT NULL AND state NOT IN ('draft', 'dropped')");
        // What was verified is not written again. Its last day may come earlier, where something follows it or somebody ends it.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enterprise_terms_stay_as_verified() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.state IN ('verified', 'replaced', 'ended') AND (
                    ROW(NEW.legal_entity_id, NEW.legal_document_id, NEW.legal_document_extraction_id, NEW.passage_at, NEW.passage_long, NEW.kind, NEW.fabric_entity_id, NEW.supplier_key, NEW.connect_source_id, NEW.service_key, NEW.partner, NEW.owes, NEW.body, NEW.holds_from, NEW.claim_days, NEW.writers, NEW.verified_by)
                    IS DISTINCT FROM ROW(OLD.legal_entity_id, OLD.legal_document_id, OLD.legal_document_extraction_id, OLD.passage_at, OLD.passage_long, OLD.kind, OLD.fabric_entity_id, OLD.supplier_key, OLD.connect_source_id, OLD.service_key, OLD.partner, OLD.owes, OLD.body, OLD.holds_from, OLD.claim_days, OLD.writers, OLD.verified_by)
                    OR coalesce(NEW.holds_to, 'infinity') > coalesce(OLD.holds_to, 'infinity') OR NEW.state IN ('draft', 'dropped')) THEN
                    RAISE EXCEPTION 'A verified term is replaced or ended and never written again.';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER enterprise_terms_stay_as_verified BEFORE UPDATE ON enterprise_terms FOR EACH ROW EXECUTE FUNCTION enterprise_terms_stay_as_verified();
        SQL);

        // A price list as it stood when it was agreed. A table brought in later under the same name changes nothing here.
        Schema::create('enterprise_term_prices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('enterprise_term_id');
            $table->unsignedInteger('line');
            $table->unsignedBigInteger('connect_source_id')->nullable();
            // How the article is called in the table it came from, as the links know it, and its own code.
            $table->string('article_key', 190)->nullable();
            $table->string('sku', 190)->nullable();
            $table->string('name', 500)->nullable();
            $table->decimal('from_pieces', 20, 6)->default(0);
            $table->decimal('price', 20, 6);

            $table->foreign(['enterprise_term_id', 'legal_entity_id'], 'enterprise_term_prices_of')->references(['id', 'legal_entity_id'])->on('enterprise_terms')->restrictOnDelete();
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'enterprise_term_prices_table')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->unique(['enterprise_term_id', 'line'], 'enterprise_term_prices_line');
            $table->index(['enterprise_term_id', 'legal_entity_id']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });
        DB::statement('ALTER TABLE enterprise_term_prices
            ADD CONSTRAINT enterprise_term_prices_of_something CHECK (price >= 0 AND from_pieces >= 0 AND num_nonnulls(article_key, sku) > 0)');

        // What the other side has credited or paid for a term, with the paper that shows it. Never worked out.
        Schema::create('enterprise_term_credits', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('enterprise_term_id');
            $table->date('on_day');
            $table->date('for_day');
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            // A credit note in the books by its account and number there, or a paper only named.
            $table->string('origin', 24)->nullable();
            $table->string('origin_key', 40)->nullable();
            $table->string('number', 120);
            $table->foreignId('said_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('said_at', 6)->useCurrent();
            $table->foreignId('taken_back_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('taken_back_at', 6)->nullable();

            $table->foreign(['enterprise_term_id', 'legal_entity_id'], 'enterprise_term_credits_of')->references(['id', 'legal_entity_id'])->on('enterprise_terms')->restrictOnDelete();
            $table->index(['enterprise_term_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('said_by');
            $table->index('taken_back_by');
        });
        DB::statement("ALTER TABLE enterprise_term_credits
            ADD CONSTRAINT enterprise_term_credits_of_the_books CHECK ((origin IS NULL) = (origin_key IS NULL)),
            ADD CONSTRAINT enterprise_term_credits_an_amount CHECK (amount > 0 AND currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT enterprise_term_credits_taken_back_by_somebody CHECK ((taken_back_at IS NULL) = (taken_back_by IS NULL))");
        // One paper is one credit, for whichever term it is written down.
        DB::statement('CREATE UNIQUE INDEX enterprise_term_credits_once ON enterprise_term_credits (legal_entity_id, enterprise_term_id, lower(number)) WHERE taken_back_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX enterprise_term_credits_one_invoice ON enterprise_term_credits (legal_entity_id, origin, origin_key) WHERE taken_back_at IS NULL AND origin IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('enterprise_term_credits');
        Schema::dropIfExists('enterprise_term_prices');
        Schema::dropIfExists('enterprise_terms');
        DB::unprepared('DROP FUNCTION IF EXISTS enterprise_terms_stay_as_verified()');
    }
};
