<?php

declare(strict_types=1);

use App\Domain\Legal\Products\MarketStatusResolver;
use App\Domain\Legal\Products\ProductComplianceVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A product's compliance file, one per market it is sold into — V4 §16 R16.1–R16.4, R16.11, R16.18.
 *
 * *"المنتج الواحد قد يكون ملتزماً في دولة وغير مكتمل التسجيل في دولة أخرى."* The owner's closing
 * sentence for §16, and the whole reason the key of the first table below is four columns wide.
 *
 * ## The key, and what each part of it is doing there
 *
 * `(product, jurisdiction, legal entity, role)`. Drop any one of the four and the sentence stops
 * being sayable:
 *
 * - Without the **jurisdiction** there is one status per product, and an approval in Kuwait reads
 *   as an approval in the UAE. §16's prohibition is in as many words: *"an approval in one market
 *   does not authorize sale in another"*.
 * - Without the **legal entity** two of the owner's companies importing the same product share one
 *   file, and the registration one of them holds answers for both.
 * - Without the **role** a file has to pick one set of duties: a manufacturer registers a product,
 *   an importer holds an import permit, a distributor may hold neither, and the same party can be
 *   each of those in a different market.
 *
 * ## Its own company_id, and why it may not inherit the product's
 *
 * `products.company_id` is NULLABLE, and `App\Models\Product` overrides
 * `companyColumnIsNullable()` to true, because one Odoo account shares a product between its
 * companies. A compliance profile inheriting that would be a private legal record scoped by
 * something that is null for most products — matched by no `whereIn`, belonging to nobody. So the
 * profile carries its own `company_id` NOT NULL, and `odoo_connection_id` beside it, because an
 * Odoo id is unique only inside its own database and a product id read without its connection is
 * another account's product.
 *
 * ## Research is a column, because the absence of a row is not a finding
 *
 * §35: *"unknown is not compliant and missing is not zero — an unresearched product-market must
 * read as unresearched, never as compliant."* The hard half of that is the opposite error: a
 * profile with no registration row can mean *nobody has looked* or *somebody looked and this
 * market needs nothing*, and those are different answers to "may we sell this". `research_state`
 * is the person's claim about which, defaulting to the one that claims nothing.
 *
 * ## The formulation and label versions are on the profile AND on the record
 *
 * R16.18: *"changing the formulation version moves the status out of approved rather than silently
 * carrying it over."* An authority approves a product as it was composed and labelled on the day it
 * decided. The profile carries what the product carries **now**; each record carries what it was
 * granted **against**; and {@see MarketStatusResolver} compares them. A
 * single version column would have no way to express the disagreement, and a reformulation would
 * silently inherit the old approval — which is the exact failure §16 names.
 *
 * Integers rather than FKs to a formulations table: R16.8's versioned formulation record is not
 * built here, and a column that merely *numbers* the version is honest about that while still
 * making the comparison the acceptance asks for. A later session replacing it with an FK changes
 * this column's type and nothing about the resolver's argument.
 *
 * ## No status column
 *
 * The market status is derived, every time, by the resolver — never stored. A stored status is a
 * second copy of a fact that moves (a validity window lapses by the clock, not by an update) and
 * the two come to disagree, which for this table means a screen reading `registered` on a
 * registration that expired last night. The same reason §19's `expansion_facts` keeps the
 * jurisdiction's coverage in a view rather than copying it into a column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_compliance_profiles', function (Blueprint $table): void {
            $table->id();

            /*
             * §29's canonical scope on every private legal record, NOT NULL and with no nullable
             * variant. Restricted rather than cascading: a legal entity with product compliance
             * files is one somebody should be told about before it goes.
             */
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();

            /*
             * Its own company, for the reason in this file's docblock. Never the product's.
             *
             * And NO `odoo_connection_id` beside it, which is worth saying because nearly every
             * other company-keyed table has one. `CompanyScope` names that column only for a model
             * whose `company_id` is nullable, to tell "belongs to no company" from "belongs to
             * another account's company"; here the column is NOT NULL, so the scope is one
             * `whereIn` on `company_id` and the connection is reachable through it.
             *
             * Carrying it anyway would put this table into `ConnectionRetention`'s census of what
             * an Odoo account holds, where none of its four lists can hold it honestly: this is not
             * mirrored data, it does not describe the connection, it must not cascade away when the
             * owner removes an account — that would delete the regulatory research they paid for —
             * and it cannot be nulled instead, because the column would have to be nullable and a
             * nullable connection column on a company-scoped model is the trap above.
             */
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();

            /*
             * The mirrored product this file is about. Restricted, not cascading: a product
             * disappearing from a resynchronisation must not take a registration number with it.
             * `App\Models\Product` is read-only mirror data and this table never writes to it.
             */
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();

            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();

            $table->string('role', 32);

            /** Whether anybody has looked. See this file's docblock and §35. */
            $table->string('research_state', 32)->default(ProductComplianceVocabulary::NOT_RESEARCHED);

            /*
             * What the product carries now. Nullable throughout: a product whose formulation
             * nobody has versioned is the ordinary state of this table on the day it ships, and a
             * default of 1 would assert a version somebody set.
             */
            $table->unsignedInteger('formulation_version')->nullable();
            $table->unsignedInteger('label_version')->nullable();

            /*
             * R16.7's regulatory classification, which is explicitly NOT the Odoo product category
             * and not the local brand. Held as scheme + code + the source it was read from, so the
             * screen can show the regulatory class and Odoo's category as two labelled facts rather
             * than one guessed one. Null until somebody researches it.
             */
            $table->string('classification_scheme', 48)->nullable();
            $table->string('classification_code', 64)->nullable();
            $table->foreignId('classification_source_version_id')->nullable()
                ->constrained('legal_source_versions')->restrictOnDelete();

            $table->text('notes')->nullable();
            $table->text('notes_ar')->nullable();

            $table->timestampTz('researched_at')->nullable();
            $table->foreignId('researched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            /*
             * One file per product per market per entity per role. A second would make "may we sell
             * this" ambiguous at exactly the moment somebody is deciding it.
             */
            $table->unique(
                ['product_id', 'jurisdiction_id', 'legal_entity_id', 'role'],
                'product_compliance_profiles_one_file_per_market',
            );

            $table->index(['legal_entity_id', 'jurisdiction_id']);
            $table->index(['company_id', 'product_id']);
        });

        $this->check('product_compliance_profiles', 'product_compliance_profiles_role_known', sprintf(
            'role IN (%s)',
            self::quoted(ProductComplianceVocabulary::ROLES),
        ));

        $this->check('product_compliance_profiles', 'product_compliance_profiles_research_state_known', sprintf(
            'research_state IN (%s)',
            self::quoted(ProductComplianceVocabulary::RESEARCH_STATES),
        ));

        /*
         * A research claim names its author and its date, or it is not a claim. §34 asks for
         * evidence to be attributable; here it is also the difference between "this market needs
         * nothing" as a finding and as a row somebody left at its default.
         */
        $this->check('product_compliance_profiles', 'product_compliance_profiles_research_is_attributed', sprintf(
            'research_state = %s OR (researched_at IS NOT NULL AND researched_by IS NOT NULL)',
            "'".ProductComplianceVocabulary::NOT_RESEARCHED."'",
        ));

        // A classification is a scheme AND a code. One without the other names a taxonomy and
        // refuses to say where in it the product sits, which is less use than saying nothing.
        $this->check('product_compliance_profiles', 'product_compliance_profiles_classification_is_whole', <<<'SQL'
            (classification_scheme IS NULL) = (classification_code IS NULL)
        SQL);

        /*
         * R16.7: *"a classification cannot be saved without a source citation."* An unsourced
         * regulatory class is this platform's opinion about which rules a product falls under, and
         * §16 forbids inventing evidence.
         */
        $this->check('product_compliance_profiles', 'product_compliance_profiles_classification_cites_a_source', <<<'SQL'
            classification_scheme IS NULL OR classification_source_version_id IS NOT NULL
        SQL);

        /*
         * ── The documents held against the market ──────────────────────────────────────────────
         *
         * One table for the registration (R16.2), the health or marketing licence (R16.4) and the
         * conformity certificate (R16.11), distinguished by `kind`. All three are the same shape —
         * a number, an issuing authority, a validity window, a decision — and §16 asks that a
         * licence be listed *distinctly* from a registration, which a kind column answers; it does
         * not ask for three tables of identical columns.
         *
         * The factory/site certificate of R16.5 is NOT here. Its subject is a manufacturing
         * facility and its operator — one certificate covers every product made on that line — so a
         * product-market row would hold one copy per product and nothing could answer "which
         * certificate covers this site".
         */
        Schema::create('product_compliance_records', function (Blueprint $table): void {
            $table->id();

            // The scope column, denormalised from the profile on purpose: `LegalEntityScope` writes
            // `whereIn` against the table it is querying, so a child row reached without a join
            // would be reached without the scope.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();

            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();

            $table->string('kind', 32);
            $table->string('status', 32);

            /*
             * R16.3: the competent regulator, from the one authority registry. Nullable, because a
             * market whose regulator nobody has recorded must render as *unknown regulator* rather
             * than as a blank — and a nullable FK is how the file says so instead of refusing the
             * record.
             */
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->nullOnDelete();

            $table->string('number', 96)->nullable();

            /** The party the document is held in the name of (R16.6), where it is not the entity. */
            $table->string('holder_name', 160)->nullable();

            /** R16.11's standard or technical regulation: 'GSO 9/2013', 'EN 71-3'. */
            $table->string('standard_reference', 96)->nullable();

            $table->date('submitted_on')->nullable();
            $table->date('decided_on')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('expires_on')->nullable();

            /*
             * What the authority decided against. Compared with the profile's current versions by
             * the resolver; see this file's docblock for why both exist.
             */
            $table->unsignedInteger('granted_for_formulation_version')->nullable();
            $table->unsignedInteger('granted_for_label_version')->nullable();

            /*
             * Whether a copy of the document itself is held, and where.
             *
             * There is no documents table in this repository yet — M7's store is where one lands —
             * so this says *document not held* honestly rather than implying an attachment that
             * does not exist. R16.13 asks for exactly that distinction, and the resolver publishes
             * it beside the status instead of folding it in: a registration whose certificate is
             * not filed is still a registration.
             */
            $table->string('document_reference', 255)->nullable();

            $table->text('notes')->nullable();
            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            /*
             * No unique index on the number alone, for `legal_entity_registrations`' reason: the
             * same string can be a registration number with one authority and something else with
             * another, and uniqueness spanning authorities refuses a legitimate record to prevent a
             * typo.
             */
            $table->unique(
                ['product_compliance_profile_id', 'kind', 'authority_id', 'number'],
                'product_compliance_records_one_document_per_authority',
            );

            $table->index(['legal_entity_id', 'kind']);
            $table->index(['product_compliance_profile_id', 'status']);

            // For R16.12's countdown, which reads every record expiring inside the widest warning
            // window across every profile. Partial, because a record with no expiry is not a
            // candidate and indexing it would make the countdown's scan proportional to the whole
            // table.
            $table->index('expires_on');
        });

        $this->check('product_compliance_records', 'product_compliance_records_kind_known', sprintf(
            'kind IN (%s)',
            self::quoted(ProductComplianceVocabulary::RECORD_KINDS),
        ));

        $this->check('product_compliance_records', 'product_compliance_records_status_known', sprintf(
            'status IN (%s)',
            self::quoted(ProductComplianceVocabulary::RECORD_STATUSES),
        ));

        // Same idiom as `legal_entity_registrations_period_ordered`, and the same reason: a window
        // that ends before it starts is in force on no day at all, and a resolver asked whether it
        // covers today would answer no while the screen shows both dates and reads as valid.
        $this->check('product_compliance_records', 'product_compliance_records_period_ordered', <<<'SQL'
            expires_on IS NULL OR effective_from IS NULL OR expires_on >= effective_from
        SQL);

        /*
         * R16.18, at the database rather than only in the resolver: *"no input combination yields a
         * marketable status without a linked approved registration row"*, and an approval with
         * neither a number nor a named authority is not a registration anybody can check. The
         * resolver enforces the rest of the chain; this makes the one claim that must never be
         * storable unstorable.
         */
        $this->check('product_compliance_records', 'product_compliance_records_an_approval_is_evidenced', sprintf(
            'status <> %s OR (number IS NOT NULL AND authority_id IS NOT NULL AND decided_on IS NOT NULL)',
            "'".ProductComplianceVocabulary::APPROVED."'",
        ));

        /*
         * A conformity certificate certifies the product against something named. Without the
         * standard it says a certificate exists and refuses to say what it certifies, which is
         * worse than no row: a reader acts on "conforms to GSO 9/2013" and cannot act on
         * "conforms".
         */
        $this->check('product_compliance_records', 'product_compliance_records_conformity_names_its_standard', sprintf(
            'kind <> %s OR standard_reference IS NOT NULL',
            "'".ProductComplianceVocabulary::CONFORMITY_CERTIFICATE."'",
        ));

        /*
         * A pending submission has a date, and nothing else is forced to.
         *
         * `submitted` means *with the authority and undecided*, so the screen counts the days since
         * it went in and the audit asks whether it has been sitting too long; both read the date
         * rather than the word, and the word without the date is a claim about an event nobody can
         * place.
         *
         * A decided record is deliberately NOT caught by this. An owner entering a registration
         * approved years ago often knows the decision date and not the filing date, and a
         * constraint that refused that row would be a constraint that made them type a date they
         * do not have — which is the fabrication the owner's standing rules forbid, enforced by the
         * database. `an_approval_is_evidenced` above asks a decided approval for the three things
         * an approval actually carries.
         */
        $this->check('product_compliance_records', 'product_compliance_records_a_submission_is_dated', sprintf(
            'status <> %s OR submitted_on IS NOT NULL',
            "'".ProductComplianceVocabulary::SUBMITTED."'",
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('product_compliance_records');
        Schema::dropIfExists('product_compliance_profiles');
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
