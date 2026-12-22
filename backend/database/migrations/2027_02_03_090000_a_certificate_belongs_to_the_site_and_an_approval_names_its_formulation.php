<?php

declare(strict_types=1);

use App\Domain\Legal\Products\ProductComplianceVocabulary;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of a product's file: who makes and imports it, where it is made, what it is made of, what
 * its label says, what is claimed for it, and what proves it is safe.
 *
 * ## What is keyed on what
 *
 * A certificate for a factory covers every product made there, so it hangs on the site and a person
 * records which product files it covers. A formulation belongs to the product and not to a market,
 * because the market does not change what is in the bottle. A label belongs to the market, because
 * the market decides its language and its warnings.
 *
 * ## Whose rows these are
 *
 * Anything that hangs on a product, a party or a site carries its own company, because it can be
 * reached without going through a product's file. Anything that hangs on a file is reached through
 * it and carries the legal entity alone, as the registrations already do. Nothing here copies the
 * product's name: the mirror holds it, and a second copy would be wrong the day it is renamed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->parties();
        $this->siteCertificates();
        $this->formulations();
        $this->labels();
        $this->claims();
        $this->safetyAndImport();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE product_compliance_records DROP CONSTRAINT IF EXISTS product_compliance_records_granted_formulation');
        DB::statement('ALTER TABLE product_compliance_profiles DROP CONSTRAINT IF EXISTS product_compliance_profiles_current_formulation');

        Schema::table('product_compliance_records', function (Blueprint $table): void {
            $table->dropColumn(['granted_for_formulation_id', 'legal_document_id']);
        });

        Schema::table('product_compliance_profiles', function (Blueprint $table): void {
            $table->dropColumn('product_formulation_id');
        });

        foreach ([
            'product_import_restrictions', 'product_safety_documents', 'product_claim_verdicts',
            'product_claims', 'product_labels', 'product_formulation_ingredients', 'product_formulations',
            'product_site_certificate_coverages', 'product_site_certificates', 'product_market_parties',
            'product_sites', 'product_parties',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function parties(): void
    {
        Schema::create('product_parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();

            $table->string('name', 200);
            $table->char('country_code', 2)->nullable();
            $table->string('registration_number', 96)->nullable();

            // The same party in the mirror, where there is one. A manufacturer nobody buys from
            // directly has no partner row, so this may not be the identity.
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'company_id']);
        });

        // One party, however many roles it holds. Two spellings of one name in one country are the
        // same party being typed twice.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX product_parties_one_row_per_party
            ON product_parties (legal_entity_id, company_id, lower(name), coalesce(country_code, ''))
        SQL);

        $this->country('product_parties');

        Schema::create('product_sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();

            /** Who operates it. */
            $table->foreignId('product_party_id')->constrained('product_parties')->restrictOnDelete();

            // Where the site is one of the entity's own premises, the row that already says so.
            $table->foreignId('legal_entity_establishment_id')->nullable()
                ->constrained('legal_entity_establishments')->nullOnDelete();

            $table->string('name', 200);
            $table->char('country_code', 2)->nullable();
            $table->string('address', 400)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'company_id']);
            $table->index('product_party_id');
        });

        $this->country('product_sites');

        Schema::create('product_market_parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();
            $table->foreignId('product_party_id')->constrained('product_parties')->restrictOnDelete();

            /** Where it is made, for the party that makes it. */
            $table->foreignId('product_site_id')->nullable()->constrained('product_sites')->restrictOnDelete();

            $table->string('role', 32);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'role']);
            $table->index('product_party_id');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX product_market_parties_one_open_role
            ON product_market_parties (product_compliance_profile_id, product_party_id, role)
            WHERE effective_to IS NULL
        SQL);

        $this->check('product_market_parties', 'product_market_parties_role_known', sprintf(
            'role IN (%s)', self::quoted(ProductComplianceVocabulary::ROLES),
        ));

        $this->ordered('product_market_parties', 'effective_from', 'effective_to');
        $this->evidencedBy('product_market_parties');
    }

    private function siteCertificates(): void
    {
        Schema::create('product_site_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_site_id')->constrained('product_sites')->restrictOnDelete();

            $table->string('kind', 32);

            // What the site was certified against, who certified it and under what number. Without
            // any one of the three the row says a certificate exists and gives nobody a way to check.
            $table->string('standard_reference', 96);
            $table->string('number', 96);
            $table->string('issued_by', 200);

            /** The regulator, where the issuing body is one this platform holds. */
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();

            $table->text('scope')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->date('withdrawn_on')->nullable();
            $table->unsignedBigInteger('legal_document_id')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'company_id']);
            $table->index('product_site_id');
            $table->index('expires_on');
        });

        $this->check('product_site_certificates', 'product_site_certificates_kind_known', sprintf(
            'kind IN (%s)', self::quoted(ProductComplianceVocabulary::SITE_CERTIFICATE_KINDS),
        ));

        $this->ordered('product_site_certificates', 'issued_on', 'expires_on');
        $this->evidencedBy('product_site_certificates');

        /*
         * That a certificate's scope reaches this product in this market is something a person read
         * on the certificate. It is never inferred from the site making the product: a factory can
         * hold a certificate for one line and make the product on another.
         */
        Schema::create('product_site_certificate_coverages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_site_certificate_id')
                ->constrained('product_site_certificates')->cascadeOnDelete();
            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestamps();

            $table->unique(
                ['product_site_certificate_id', 'product_compliance_profile_id'],
                'product_site_certificate_coverages_once',
            );
            $table->index('product_compliance_profile_id');
        });
    }

    private function formulations(): void
    {
        Schema::create('product_formulations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();

            /** Counts up per product. A change of composition is the next row, never an edit. */
            $table->unsignedInteger('version');

            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'company_id', 'product_id', 'version'], 'product_formulations_one_per_version');
            $table->unique(['id', 'version'], 'product_formulations_id_version_unique');
            $table->index('product_id');
        });

        $this->check('product_formulations', 'product_formulations_version_starts_at_one', 'version >= 1');
        $this->evidencedBy('product_formulations');

        Schema::create('product_formulation_ingredients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_formulation_id')->constrained('product_formulations')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 200);

            /** The registry number a rule can match on where two names mean one substance. */
            $table->string('identifier', 64)->nullable();
            $table->string('purpose', 120)->nullable();

            // Not recorded is not nought. A limit compared with an empty column has to answer that
            // nobody knows, so the column stays empty.
            $table->decimal('percentage', 9, 6)->nullable();
            $table->timestamps();

            $table->index('product_formulation_id');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX product_formulation_ingredients_named_once
            ON product_formulation_ingredients (product_formulation_id, lower(name))
        SQL);

        $this->check('product_formulation_ingredients', 'product_formulation_ingredients_percentage_is_one', <<<'SQL'
            percentage IS NULL OR (percentage >= 0 AND percentage <= 100)
        SQL);

        /*
         * The profile and the grant each name a formulation as well as number it. The pair is held
         * together by one foreign key over both columns, so the number a reader sees and the row it
         * opens can never disagree. A number with no row stays possible: files kept before
         * formulations were recorded already have one.
         */
        Schema::table('product_compliance_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('product_formulation_id')->nullable()->after('formulation_version');
        });

        Schema::table('product_compliance_records', function (Blueprint $table): void {
            $table->unsignedBigInteger('granted_for_formulation_id')->nullable()->after('granted_for_formulation_version');

            // The paper itself, now that there is a place to keep it. `document_reference` stays
            // for a paper that is held somewhere else.
            $table->unsignedBigInteger('legal_document_id')->nullable()->after('document_reference');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE product_compliance_profiles
            ADD CONSTRAINT product_compliance_profiles_current_formulation
            FOREIGN KEY (product_formulation_id, formulation_version)
            REFERENCES product_formulations (id, version) ON DELETE RESTRICT
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE product_compliance_records
            ADD CONSTRAINT product_compliance_records_granted_formulation
            FOREIGN KEY (granted_for_formulation_id, granted_for_formulation_version)
            REFERENCES product_formulations (id, version) ON DELETE RESTRICT
        SQL);

        $this->check('product_compliance_profiles', 'product_compliance_profiles_formulation_is_numbered', <<<'SQL'
            product_formulation_id IS NULL OR formulation_version IS NOT NULL
        SQL);

        $this->check('product_compliance_records', 'product_compliance_records_formulation_is_numbered', <<<'SQL'
            granted_for_formulation_id IS NULL OR granted_for_formulation_version IS NOT NULL
        SQL);

        DB::statement('CREATE INDEX product_compliance_profiles_by_formulation ON product_compliance_profiles (product_formulation_id)');
        DB::statement('CREATE INDEX product_compliance_records_by_formulation ON product_compliance_records (granted_for_formulation_id)');
        $this->evidencedBy('product_compliance_records');
    }

    private function labels(): void
    {
        Schema::create('product_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();

            /** One edition of the label. A bilingual pack is two rows of the same edition. */
            $table->unsignedInteger('version');
            $table->char('language', 2);

            /** The composition the label describes. */
            $table->foreignId('product_formulation_id')->nullable()
                ->constrained('product_formulations')->restrictOnDelete();

            $table->text('text')->nullable();

            /** Which of the known elements the person saw on it. */
            $table->jsonb('elements')->default('[]');

            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['product_compliance_profile_id', 'version', 'language'], 'product_labels_one_per_language');
            $table->index('product_formulation_id');
            $table->index('legal_entity_id');
        });

        $this->check('product_labels', 'product_labels_version_starts_at_one', 'version >= 1');
        $this->check('product_labels', 'product_labels_language_is_a_code', "language ~ '^[a-z]{2}$'");
        $this->check('product_labels', 'product_labels_elements_are_a_list', "jsonb_typeof(elements) = 'array'");
        $this->evidencedBy('product_labels');
    }

    private function claims(): void
    {
        Schema::create('product_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->text('text');
            $table->text('text_ar')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('retired_at')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'company_id']);
            $table->index('product_id');
        });

        Schema::create('product_claim_verdicts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_claim_id')->constrained('product_claims')->cascadeOnDelete();
            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();

            $table->string('verdict', 32)->default(ProductComplianceVocabulary::CLAIM_NOT_RESEARCHED);
            $table->foreignId('legal_rule_version_id')->nullable()
                ->constrained('legal_rule_versions')->restrictOnDelete();
            $table->text('reasoning')->nullable();
            $table->unsignedBigInteger('legal_document_id')->nullable();

            // A model may suggest a verdict. It stays a suggestion until a person approves it, and
            // nothing below can be `approved` without the approval that did it.
            $table->string('provenance', 16)->default('human');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('state', 16)->default('proposed');
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->unsignedBigInteger('superseded_by_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_compliance_profile_id', 'state']);
            $table->index('legal_entity_id');
            $table->foreign('superseded_by_id')->references('id')->on('product_claim_verdicts')->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX product_claim_verdicts_one_in_force
            ON product_claim_verdicts (product_claim_id, product_compliance_profile_id)
            WHERE state = 'approved'
        SQL);

        $this->check('product_claim_verdicts', 'product_claim_verdicts_verdict_known', sprintf(
            'verdict IN (%s)', self::quoted(ProductComplianceVocabulary::CLAIM_VERDICTS),
        ));

        // A verdict is what a rule says about a claim. With no rule there is no verdict, only
        // somebody's opinion of the law.
        $this->check('product_claim_verdicts', 'product_claim_verdicts_cites_its_rule', sprintf(
            "verdict = '%s' OR legal_rule_version_id IS NOT NULL", ProductComplianceVocabulary::CLAIM_NOT_RESEARCHED,
        ));

        $this->check('product_claim_verdicts', 'product_claim_verdicts_state_known', "state IN ('proposed', 'approved', 'rejected', 'superseded')");
        $this->check('product_claim_verdicts', 'product_claim_verdicts_provenance_known', "provenance IN ('human', 'ai_proposed')");
        $this->check('product_claim_verdicts', 'product_claim_verdicts_confidence_is_a_proposal', "confidence IS NULL OR provenance = 'ai_proposed'");
        $this->check('product_claim_verdicts', 'product_claim_verdicts_approved_by_somebody', <<<'SQL'
            state <> 'approved' OR (approval_id IS NOT NULL AND decided_by IS NOT NULL AND decided_at IS NOT NULL)
        SQL);
        $this->evidencedBy('product_claim_verdicts');
    }

    private function safetyAndImport(): void
    {
        Schema::create('product_safety_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('title', 200);
            $table->text('summary')->nullable();

            // Who reviewed it and when. An assessment nobody signed is a file and not a review.
            $table->string('reviewed_by', 160);
            $table->date('reviewed_on');
            $table->date('review_due_on')->nullable();

            $table->unsignedBigInteger('legal_document_id')->nullable();
            $table->unsignedBigInteger('superseded_by_id')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_compliance_profile_id', 'kind']);
            $table->index('legal_entity_id');
            $table->foreign('superseded_by_id')->references('id')->on('product_safety_documents')->nullOnDelete();
        });

        $this->check('product_safety_documents', 'product_safety_documents_kind_known', sprintf(
            'kind IN (%s)', self::quoted(ProductSafetyVocabulary::SAFETY_DOCUMENTS),
        ));
        $this->ordered('product_safety_documents', 'reviewed_on', 'review_due_on');
        $this->evidencedBy('product_safety_documents');

        Schema::create('product_import_restrictions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->foreignId('product_compliance_profile_id')
                ->constrained('product_compliance_profiles')->cascadeOnDelete();
            $table->string('kind', 32);

            // The rule it comes from, and not optional: a restriction with nothing behind it is a
            // rumour that stops a shipment.
            $table->foreignId('legal_rule_version_id')->constrained('legal_rule_versions')->restrictOnDelete();

            $table->string('summary', 500);
            $table->string('summary_ar', 500)->nullable();
            $table->decimal('quota_quantity', 20, 6)->nullable();
            $table->string('quota_unit', 48)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('product_compliance_profile_id');
            $table->index('legal_entity_id');
        });

        $this->check('product_import_restrictions', 'product_import_restrictions_kind_known', sprintf(
            'kind IN (%s)', self::quoted(ProductComplianceVocabulary::IMPORT_RESTRICTION_KINDS),
        ));
        $this->check('product_import_restrictions', 'product_import_restrictions_quota_has_a_unit', <<<'SQL'
            (quota_quantity IS NULL) = (quota_unit IS NULL)
        SQL);
        $this->ordered('product_import_restrictions', 'effective_from', 'effective_to');
    }

    /**
     * Pin a row's evidence to a document of the same legal person.
     *
     * The key covers the entity as well as the document, so a file can never cite another entity's
     * paper, and only the document's own column is cleared if the document goes.
     */
    private function evidencedBy(string $table): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %1$s_document_foreign
             FOREIGN KEY (legal_document_id, legal_entity_id) REFERENCES legal_documents (id, legal_entity_id)
             ON DELETE SET NULL (legal_document_id)',
            $table,
        ));

        DB::statement(sprintf('CREATE INDEX %1$s_by_document ON %1$s (legal_document_id)', $table));
    }

    private function country(string $table): void
    {
        $this->check($table, $table.'_country_is_a_code', "country_code IS NULL OR country_code ~ '^[A-Z]{2}$'");
    }

    private function ordered(string $table, string $from, string $to): void
    {
        $this->check($table, $table.'_period_ordered', "{$to} IS NULL OR {$from} IS NULL OR {$to} >= {$from}");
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
