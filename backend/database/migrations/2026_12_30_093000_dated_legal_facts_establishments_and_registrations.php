<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V4 §5's dated facts about a legal entity, and the two kinds of thing it has rather than is.
 *
 * ## One fact table, not fifteen
 *
 * §5 lists what onboarding must capture: "country, state/emirate/free zone, entity form, tax
 * classification/residency, formation date, shareholders and dated ownership percentages, UBO,
 * licensed and actual activities, markets, customer/supplier countries, employees, branches,
 * warehouses, bank/accounting sources, tax registrations, fiscal periods, licenses/certificates
 * and assigned advisors."
 *
 * The handful of those that identify the entity are columns on `legal_entities`. The rest are
 * rows here, because they share one shape exactly: a value, a date it became true in law, a date
 * it stopped, where it came from, and whether anybody has checked it. Fifteen tables would repeat
 * that shape fifteen times and get the masking rule wrong in at least one of them — and the masking
 * rule is §5's "Protect beneficial owner, bank and advisor data with field-level access and
 * masking", which is the most disclosive thing in V4.
 *
 * So sensitivity is **not a column here**. It is derived from `fact_key` by
 * `LegalFactKey::isSensitive()`, which cannot drift: a stored flag could be written `false` on a
 * shareholding row by any writer that forgot, and the row would then be served to a reader holding
 * only `legal.view`. Derived, the shareholding is masked because of what it is.
 *
 * ## Two clocks, and they are not the same clock
 *
 * §8: "Keep legal-effective time separate from system-recorded time."
 *
 *   `effective_from` / `effective_to` — when the fact was true **in law**. A shareholding
 *       transferred in March is effective in March, whoever entered it in December.
 *   `recorded_at`                    — when this platform was told. Never backdated.
 *
 * Conflating them is how a system comes to report that a company was compliant in March because
 * somebody entered the evidence in December. Two columns, and `AsOfTest` holds the engine to
 * reading the first when it answers a question about the past.
 *
 * ## Four provenances, kept apart on purpose
 *
 * §5: "Keep observed facts, user assertions, AI-extracted proposals, and verified facts distinct."
 *
 *   `observed`    — read from a source this platform mirrors. Odoo said so.
 *   `asserted`    — a person typed it. True because somebody takes responsibility for it.
 *   `ai_proposed` — a model extracted it from a document. **Not a fact yet.**
 *   `verified`    — a person checked it against evidence and signed for it.
 *
 * `ai_proposed` is the one that has to stay visibly apart. §7 allows the AI to "propose rules,
 * parse texts, flag ambiguities and draft analyses" and forbids it to produce "an authoritative
 * unreviewed statutory calculation". A proposal that silently joined the fact set would be exactly
 * that, one step removed — the applicability engine would read it, an obligation would appear, and
 * nothing on the screen would say a model had invented the shareholding it rested on. So the
 * engine reads `LegalEntityFact::authoritative()`, which excludes it, and a proposal becomes a fact
 * only by a person recording a new row.
 *
 * ## Superseding, not updating
 *
 * A fact that changes is closed (`effective_to`) and a new row opens. `superseded_by_id` points
 * forward so the chain is walkable. §8: "Prevent silent retroactive rewriting of prior filings or
 * decisions" — a filing made last year cites the fact rows that were effective then, and those rows
 * are still there to be cited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_entity_facts', function (Blueprint $table) {
            $table->id();

            // §29's scope column. NOT NULL on every private V4 table, with no nullable variant
            // anywhere, which is what lets `LegalEntityScope` be one predicate and one failure mode.
            $table->foreignId('legal_entity_id')->constrained()->cascadeOnDelete();

            // Declared in `LegalFactKey`, not constrained here. A CHECK would have to be altered by
            // a migration every time a jurisdiction turns out to need a fact nobody anticipated,
            // and §6 forbids the shape of system where adding a country means changing code. The
            // declared set is held by a test instead: `LegalFactKeyTest` fails on a key written
            // anywhere in the codebase that the catalogue does not declare.
            $table->string('fact_key', 48);

            // Typed per key by `LegalFactKey::validate()`. jsonb rather than a column per shape
            // because a shareholding is a name, a percentage and a class; an activity is a code and
            // a label; a market is a country. Three columns would be null two times in three.
            $table->jsonb('value');

            $table->string('provenance', 16);

            // 0.0000 to 1.0000. Only an `ai_proposed` row may carry one — an assertion is as
            // confident as the person who made it and a verification is as confident as the
            // evidence, and attaching a number to either would invite averaging them, which is how
            // a review signature comes to be worth 0.87 of a review signature.
            $table->decimal('confidence', 5, 4)->nullable();

            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            // System-recorded time, §8's second clock. Defaulted in the database rather than in PHP
            // so that an import cannot quietly claim to have been told something last year.
            $table->timestamp('recorded_at')->useCurrent();

            $table->foreignId('superseded_by_id')->nullable()->constrained('legal_entity_facts')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();

            // Where it came from, in words, until §8's source registry exists in M2. A free note is
            // honest about being a note; a `source_id` pointing at a table that does not exist yet
            // would not be.
            $table->text('source_note')->nullable();

            $table->timestamps();

            // The read the applicability engine makes: this entity, this kind of fact, as of a
            // date. Leading with the scope column so the index is also the one the scope uses.
            $table->index(['legal_entity_id', 'fact_key', 'effective_from']);
            $table->index(['legal_entity_id', 'provenance']);
            $table->index('superseded_by_id');
        });

        $this->check('legal_entity_facts', 'legal_entity_facts_provenance_known', 'provenance', [
            'observed', 'asserted', 'ai_proposed', 'verified',
        ]);

        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_facts ADD CONSTRAINT legal_entity_facts_period_ordered '
            .'CHECK (effective_to IS NULL OR effective_to >= effective_from)'
        );

        // Confidence belongs to a proposal and to nothing else. See the column note above.
        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_facts ADD CONSTRAINT legal_entity_facts_confidence_is_a_proposal CHECK ('
            ."confidence IS NULL OR (provenance = 'ai_proposed' AND confidence >= 0 AND confidence <= 1)"
            .')'
        );

        // A verified fact says who verified it and when. Both or neither: a row claiming
        // verification with nobody's name on it is the one kind of provenance that is worse than
        // no provenance, because §9 lets it close an obligation.
        //
        // Which is why this CHECK stays, even though `verified_by` is ON DELETE SET NULL and a
        // HARD delete of that user is therefore refused by it. The refusal is the better failure.
        // It does not arise in ordinary operation: `User` is soft-deleted everywhere in this
        // codebase and nothing in `app/` calls `forceDelete()`.
        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_facts ADD CONSTRAINT legal_entity_facts_verified_is_attributed CHECK ('
            ."provenance <> 'verified' OR (verified_by IS NOT NULL AND verified_at IS NOT NULL)"
            .')'
        );

        // A fact cannot supersede itself.
        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_facts ADD CONSTRAINT legal_entity_facts_not_own_successor '
            .'CHECK (superseded_by_id IS NULL OR superseded_by_id <> id)'
        );

        /*
         * §5: "Distinguish legal entity, ERP connection/company, branch, establishment, warehouse,
         * tax registration, and planned scenario."
         *
         * A branch is not a legal entity — it has no separate legal personality — so it is not a
         * row in `legal_entities` with a parent. It is a place where this entity operates, which
         * can create an obligation of its own (a municipality licence, a local filing) without
         * creating a second taxpayer. That distinction is the reason the table exists: a system
         * that models branches as entities over-counts every group-level compliance figure by the
         * number of branches.
         *
         * `warehouse_id` reaches the existing mirror rather than copying it. It is nullable and
         * checked in the application against the reader's company scope on write, because a
         * warehouse belongs to a company and this table is scoped by legal entity — the two are
         * linked through `legal_entity_companies` and the check has to be made where both are
         * known.
         */
        Schema::create('legal_entity_establishments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('name');
            $table->string('name_ar')->nullable();

            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();
            $table->string('country_code', 2)->nullable();
            $table->string('licence_number', 96)->nullable();
            $table->string('address')->nullable();

            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();

            $table->date('opened_on')->nullable();
            $table->date('closed_on')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'kind']);
            $table->index('jurisdiction_id');
        });

        $this->check('legal_entity_establishments', 'legal_entity_establishments_kind_known', 'kind', [
            'branch', 'establishment', 'office', 'warehouse', 'factory', 'retail_outlet', 'representative_office',
        ]);

        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_establishments ADD CONSTRAINT legal_entity_establishments_period_ordered '
            .'CHECK (closed_on IS NULL OR opened_on IS NULL OR closed_on >= opened_on)'
        );

        /*
         * A tax registration: the entity's identity *with one authority*, which is a different
         * thing again from the entity's identity in law. One legal person can hold a VAT number in
         * the UAE, a corporate tax registration with the same authority, and an EIN with the IRS,
         * each with its own number, its own periods and its own start date — and §10 needs all
         * three separately, because the obligations hanging off them differ.
         *
         * No unique index on the number alone. The same string can legitimately be a registration
         * number with one authority and something else with another, and uniqueness that spans
         * authorities would refuse a legitimate record to prevent a typo.
         */
        Schema::create('legal_entity_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->nullOnDelete();

            // 'vat', 'corporate_tax', 'withholding', 'payroll', 'customs', 'commercial_licence'.
            // A string validated by `LegalRegistrationKind` rather than a CHECK, for §6's reason:
            // a jurisdiction can require a registration kind nobody has met before, and adding one
            // must not be a migration.
            $table->string('kind', 32);

            $table->string('number', 96)->nullable();
            $table->string('status', 16)->default('active');

            $table->date('registered_on')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            // How often this registration obliges a return. Days rather than a named period, so a
            // jurisdiction with a 61-day cycle is expressible; null where the cycle is event-driven
            // or simply not yet researched, which §9 requires be distinguishable from annual.
            $table->unsignedSmallInteger('filing_period_days')->nullable();

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'authority_id', 'kind', 'number']);
            $table->index(['legal_entity_id', 'kind']);
            $table->index('jurisdiction_id');
        });

        $this->check('legal_entity_registrations', 'legal_entity_registrations_status_known', 'status', [
            'pending', 'active', 'suspended', 'deregistered', 'expired',
        ]);

        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_registrations ADD CONSTRAINT legal_entity_registrations_period_ordered '
            .'CHECK (effective_to IS NULL OR effective_from IS NULL OR effective_to >= effective_from)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_entity_registrations');
        Schema::dropIfExists('legal_entity_establishments');
        Schema::dropIfExists('legal_entity_facts');
    }

    /**
     * A CHECK that a column holds one of a known set. See the jurisdiction migration's note.
     *
     * @param  list<string>  $values
     */
    private function check(string $table, string $name, string $column, array $values): void
    {
        foreach ($values as $value) {
            if (preg_match('/^[a-z_]+$/', $value) !== 1) {
                throw new InvalidArgumentException("Refusing to build a CHECK from '{$value}'.");
            }
        }

        $list = implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));

        Schema::getConnection()->statement(
            "ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$column} IN ({$list}))"
        );
    }
};
