<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V4 §5's canonical legal identity: a table beside `companies`, not a column added to it.
 *
 * ## Why not extend `companies`
 *
 * §5 requires four kinds of entity to work: an Odoo-linked company, a company present in **more
 * than one** Odoo account, a standalone legal entity with no ERP at all, and a Planned Company
 * record for an entity that does not yet exist. And it forbids two shortcuts by name: "Do not
 * duplicate a real company or use dummy Odoo IDs."
 *
 * `companies` cannot carry those. It is a mirror of `res.company`, keyed `(odoo_connection_id,
 * odoo_id)` with both columns NOT NULL and a unique index across them, and the whole sync layer
 * upserts on that pair. Making the two nullable would have four consequences, each worse than the
 * last: `CompanyContext::connectionIds()` plucks `odoo_connection_id` and would start returning
 * null into a set that `CompanyScope` puts in a `whereIn`; the unique index would stop meaning
 * anything, so two standalone entities with no Odoo id would collide on NULL; every sync path
 * would have to learn the difference between a row Odoo told us about and a row the owner typed;
 * and a planned company — an entity that may never exist — would be indistinguishable in the
 * mirror from one that does.
 *
 * So the concepts are separated instead, which is what §5 actually describes when it says
 * "Distinguish legal entity, ERP connection/company, branch, establishment, warehouse, tax
 * registration, and planned scenario", and what it presupposes when it asks for "explicit verified
 * linking/unlinking with audit history" — linking is only a thing if there are two things to link.
 *
 *   `companies`        — what an Odoo database says exists. Mirror. Never written by a person.
 *   `legal_entities`   — what exists in law, or is planned to. Written by a person. Never synced.
 *   `legal_entity_companies` — the verified, audited, reversible claim that those are the same
 *                        legal person.
 *
 * `companies` is untouched by this migration. Not one column added, not one constraint relaxed.
 * That is the point: 4,266 backend tests pass against its current shape, and the isolation
 * guarantees V3 spent a release establishing all rest on `(odoo_connection_id, odoo_id)` being
 * exactly what it says.
 *
 * ## The scope column, and why it is NOT NULL everywhere
 *
 * §29: "Every private legal record must carry a canonical legal-entity/workspace scope and any
 * source connection/database provenance", and "Legal entities without Odoo must have the same
 * fail-closed authorization, not an unscoped exception."
 *
 * So every private V4 table carries `legal_entity_id` NOT NULL, and `LegalEntityScope` is a single
 * predicate with a single failure mode. That is deliberately simpler than `CompanyScope`, which
 * needs two predicates because Odoo leaves `company_id` null on rows it shares between the
 * companies of one database. Nothing here is shared between legal entities — a legal fact belongs
 * to exactly one legal person, by definition — so the nullable case does not arise, and with it
 * neither does the trap that `company_id IS NULL` matches shared rows from **every** Odoo account
 * the installation has ever connected to.
 *
 * `odoo_connection_id` is carried on the link table as provenance, for §29's second half: a legal
 * record derived from Odoo evidence can say which database the evidence came from, and a record
 * the owner typed says nothing because there is nothing to say.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_entities', function (Blueprint $table) {
            $table->id();

            // §5's "Planned Company records (without requiring Odoo)". A planned entity is not a
            // lesser registered one: it has no registration number, its formation date is a
            // target rather than a fact, and §20's simulator may reason about it — but it must
            // never appear in a compliance total as though it were subject to anything, so the
            // distinction is a column rather than a convention.
            $table->string('kind', 16)->default('registered');

            // §18's lifecycle. Dissolution is recorded, never deleted: an entity that no longer
            // exists still filed returns, and those filings keep pointing here.
            $table->string('status', 16)->default('active');

            $table->string('name');
            $table->string('name_ar')->nullable();
            $table->string('short_name')->nullable();

            // Where the entity is a legal person. NOT NULL: an entity with no country has no law
            // that applies to it, which makes every obligation question unanswerable rather than
            // merely unanswered.
            $table->string('country_code', 2);

            // The precise jurisdiction, once the registry holds it. Nullable because an entity can
            // be onboarded before anybody has built out its emirate or free zone, and §4 would
            // rather show `unknown` than refuse the record.
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();

            // 'LLC', 'FZ-LLC', 'WLL', 'sole_establishment'. A free string in M1 and validated
            // against the registry's entity forms in M2, when §6's forms exist to validate it
            // against. A CHECK constraint now would hardcode the forms of the countries that
            // happen to be known today, which is exactly what §6 forbids.
            $table->string('entity_form', 48)->nullable();

            $table->string('registration_number', 96)->nullable();
            $table->string('tax_identification_number', 96)->nullable();

            $table->date('formation_date')->nullable();
            $table->date('dissolution_date')->nullable();

            // §10: "Support jurisdictional tax currencies and legally required conversion bases
            // rather than assuming management KWD reporting currency." This is the entity's own
            // functional currency, which is a legal and accounting fact about it, and is not the
            // currency any dashboard chooses to present.
            $table->string('functional_currency', 3)->nullable();
            $table->string('tax_residency_country', 2)->nullable();

            // Presentation only, matching `companies.accent_color`, so the Legal Center's selector
            // can colour an entity the way the company selector already colours a company.
            $table->string('accent_color', 9)->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('country_code');
            $table->index('kind');
            $table->index('status');
            $table->index('jurisdiction_id');
        });

        $this->check('legal_entities', 'legal_entities_kind_known', 'kind', ['registered', 'planned']);
        $this->check('legal_entities', 'legal_entities_status_known', 'status', [
            'draft', 'active', 'dormant', 'suspended', 'liquidating', 'dissolved',
        ]);

        // A planned entity has no registration number and no tax id, because it is not registered.
        // Enforced in the database rather than only in a form: §5 forbids "dummy" identifiers, and
        // a planned row carrying a registration number is exactly that, however it got there.
        Schema::getConnection()->statement(
            'ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_planned_is_unregistered CHECK ('
            ."kind <> 'planned' OR (registration_number IS NULL AND tax_identification_number IS NULL)"
            .')'
        );

        // An entity dissolved on a date must say it is dissolved, and one that is not dissolved
        // must not carry the date. Two halves of one fact that drifted apart in every system that
        // kept them in separate columns without a constraint.
        Schema::getConnection()->statement(
            'ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_dissolution_agrees CHECK ('
            ."(status = 'dissolved') = (dissolution_date IS NOT NULL)"
            .')'
        );

        Schema::getConnection()->statement(
            'ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_dissolved_after_formed CHECK ('
            .'dissolution_date IS NULL OR formation_date IS NULL OR dissolution_date >= formation_date'
            .')'
        );

        // §30: "detect identity conflicts". Two registered entities in one country cannot share a
        // registration number — that is what a registration number is. Partial, because the column
        // is nullable for the many entities whose number nobody has entered yet, and Postgres would
        // otherwise treat every NULL as distinct and enforce nothing at all where it matters least
        // while blocking nothing where it matters most.
        Schema::getConnection()->statement(
            'CREATE UNIQUE INDEX legal_entities_registration_unique '
            .'ON legal_entities (country_code, registration_number) '
            .'WHERE registration_number IS NOT NULL'
        );

        /*
         * The link. §5: "Use explicit verified linking/unlinking with audit history."
         *
         * Append-mostly: an unlink sets `link_state` on the existing row and leaves it there, and
         * a later re-link inserts a new row, so the table reads as a history rather than a current
         * state. The partial unique index below is what makes "current state" a derivable thing
         * anyway, and it is the no-duplication rule §5 asks for, in the database:
         *
         *   one Odoo company belongs to at most one live legal entity.
         *
         * A second entity claiming the same company is refused by Postgres, not by a controller,
         * which matters because the controller is not the only writer — an import, a seeder and a
         * future AI proposal all reach this table, and §5's prohibition has to hold for all of
         * them.
         *
         * The reverse is deliberately NOT constrained. One legal entity may hold several companies,
         * which is §5's "multiple-source companies": the same legal person mirrored in two Odoo
         * accounts, or appearing as two `res.company` rows in one. That is the case that cannot be
         * modelled inside `companies` at all, and it is the reason this table exists.
         */
        Schema::create('legal_entity_companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            // §29's provenance, denormalised from `companies` so that resolving which Odoo accounts
            // an entity touches is one index read rather than a join — and so that the row still
            // says which database it came from after the company has been deleted from the mirror.
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();

            $table->string('link_state', 16)->default('proposed');

            // Who claimed it, who confirmed it, who took it back. §5 asks for the history; this is
            // the history. A proposal from §7's AI arrives as `proposed` with `proposed_by` null
            // and an `ai_` source recorded in `reason`, and can never be the row that verifies
            // itself: `verified_by` is a user id, and the AI does not have one.
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('proposed_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('unlinked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('unlinked_at')->nullable();

            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'link_state']);
            $table->index('company_id');
            $table->index('odoo_connection_id');
        });

        $this->check('legal_entity_companies', 'legal_entity_companies_state_known', 'link_state', [
            'proposed', 'verified', 'rejected', 'unlinked',
        ]);

        // One live link per company. 'rejected' and 'unlinked' are not live, so history accumulates
        // without ever blocking a correction.
        Schema::getConnection()->statement(
            'CREATE UNIQUE INDEX legal_entity_companies_one_live_per_company '
            ."ON legal_entity_companies (company_id) WHERE link_state IN ('proposed', 'verified')"
        );

        // A verified link says who verified it and when. Both or neither.
        //
        // `verified_by` is ON DELETE SET NULL, so a HARD delete of that user would strip the name
        // and this CHECK would then refuse the delete. Deliberate, and the loud failure of the two:
        // a link that claims a person verified it, with nobody's name on it, is worse than a
        // refusal — the link is what grants readers of that company access to the entity's facts.
        // It does not arise in ordinary operation, because `User` is soft-deleted everywhere in
        // this codebase and nothing in `app/` calls `forceDelete()`. A future erasure path has to
        // decide what becomes of these rows — refuse with a reason, or denormalise the name into a
        // label column and then null the key — rather than relax this.
        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_companies ADD CONSTRAINT legal_entity_companies_verified_is_attributed '
            ."CHECK (link_state <> 'verified' OR (verified_by IS NOT NULL AND verified_at IS NOT NULL))"
        );

        Schema::getConnection()->statement(
            'ALTER TABLE legal_entity_companies ADD CONSTRAINT legal_entity_companies_unlinked_is_attributed '
            ."CHECK (link_state <> 'unlinked' OR unlinked_at IS NOT NULL)"
        );

        /*
         * Direct access grants, for the entities no company grant can reach.
         *
         * A staff member who may read company A automatically reads the legal entity A is linked
         * to — derived, in `LegalEntityContext`, so that there is one grant to audit and no second
         * place to forget. This table is for the two cases that derivation cannot cover: a
         * standalone legal entity and a planned one, neither of which has a company to be reached
         * through.
         *
         * It is a union, never an intersection. A row here widens; nothing here narrows. That is
         * the same shape as `user_company_access`, and the reason an entity with no row anywhere is
         * invisible to everyone but the owner — fail-closed by having no grant, rather than by a
         * check somebody has to remember to write.
         */
        Schema::create('user_legal_entity_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_legal_entity_access');
        Schema::dropIfExists('legal_entity_companies');
        Schema::dropIfExists('legal_entities');
    }

    /**
     * A CHECK that a column holds one of a known set. See the note in the jurisdiction migration:
     * values are this file's own constants and are refused unless they are lowercase and
     * underscores, because DDL takes no bound parameters.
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
