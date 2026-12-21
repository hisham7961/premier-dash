<?php

declare(strict_types=1);

use App\Domain\Legal\Risk\RiskVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The legal risk register — V4 §21.
 *
 * One row per risk or potential violation, carrying the fourteen things the owner enumerates. The
 * schema's whole job is to keep three claims apart that a single table would quietly merge.
 *
 * ## A suspicion, a finding and a determination are not the same row with a different flag
 *
 * R21.8: *"Keep possible risks, established findings and legally determined penalties as three
 * distinct record classes, with promotion between them refused unless linked evidence and a
 * recorded authorised reviewer attestation are present."*
 *
 * `determination` is that class. `possible` is what this platform reached on its own — a rule
 * matched, or a model read a document. `established` means a named person looked at the evidence
 * and attested. `determined` means an authority decided, and the document that says so is on the
 * row. The CHECKs below make each step cost what it should: an established risk names its
 * reviewer and the date, a determined one names the authority's document as well, and §33's line
 * holds at the schema — an `ai_proposed` row can never be either.
 *
 * ## A potential penalty is never an imposed one
 *
 * §35, verbatim. `penalty_basis` is `Stratum`'s vocabulary, and only `actual` means an authority
 * has imposed the amount. Every total in this module filters on it rather than summing the column,
 * and a penalty amount with no basis is refused outright: an amount with nothing saying what it
 * rests on is the exact shape of a potential penalty presented as a liability.
 *
 * ## Severity, likelihood and confidence are three columns
 *
 * R21.17, and the reason is in the Data Quality Center's own docblock: a severity scaled by how
 * likely or how common something is stops being a statement about consequence. A critical risk
 * that is unlikely is still critical. Nothing here multiplies them, and `RiskSeverityTest` holds
 * that from the other side.
 *
 * ## Dated twice, like every other record in this module
 *
 * `detected_on` is when somebody noticed; `statutory_deadline` is when the law wants it dealt
 * with; `recorded_at` is the system clock. §8's legal-effective time against the system clock,
 * exactly as `legal_entity_facts` keeps them.
 *
 * ## Scope
 *
 * `legal_entity_id` is NOT NULL and `LegalEntityScope` filters every query. R21.2 asks for no
 * nullable variant, and the reason is the one that recurs through this module: a nullable scope
 * column is a row every reader can see, and the first time one is written nobody notices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_risks', function (Blueprint $table): void {
            $table->id();

            // The scope. NOT NULL, and cascade like everything else belonging to one legal person.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Where it bites. Restricted, like every other jurisdiction reference: a risk detached
            // from its jurisdiction is a risk under nobody's law.
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();

            // §21's bilingual description. Both required: a register half of whose rows are
            // readable is a register the owner cannot use in their own language.
            $table->string('title', 255);
            $table->string('title_ar', 255);
            $table->text('description');
            $table->text('description_ar');

            // ── The three independent judgements (R21.17) ──
            $table->string('severity', 16);
            $table->string('likelihood', 16);

            /*
             * How sure the platform is of the *facts*, not of the severity. Same shape as
             * `legal_entity_facts.confidence` — decimal(5,4), nullable — so a model's reading and
             * a person's both land in a column with one meaning. Null is "nobody expressed one",
             * which is different from zero.
             */
            $table->decimal('confidence', 5, 4)->nullable();

            // ── What kind of claim this is (R21.8) ──
            $table->string('determination', 16)->default(RiskVocabulary::POSSIBLE);

            /*
             * Where it came from. The same four provenances the facts table uses, and the same
             * line: a risk a model proposed is a proposal until a person says otherwise.
             */
            $table->string('provenance', 16);

            // Who attested, and when. Required by the CHECK below for anything past `possible`.
            $table->foreignId('attested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('attested_at')->nullable();

            /*
             * The authority's own document, for a determined risk. Text rather than a foreign key:
             * it names a decision, an assessment or a judgment that lives outside this platform,
             * and a key would claim this database holds it.
             */
            $table->text('determining_document')->nullable();

            // ── What makes the conduct a violation (R21.3) ──
            //
            // Pinned at detection, so a later rule change never silently rewrites an existing
            // risk. Restricted: a cited version cannot be deleted out from under the citation.
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();

            // The article, clause or paragraph within that text.
            $table->string('source_locator', 255)->nullable();

            /*
             * ── The conditions it holds under, and whether they matched (R21.5) ──
             *
             * A machine-evaluable expression and the trace of evaluating it — each condition named,
             * and whether it matched, did not match, or could not be determined. Free text here
             * would make the register unauditable: "applies to importers" is not something a later
             * reader can re-evaluate against the entity as it now stands.
             */
            $table->jsonb('conditions')->default(DB::raw("'{}'::jsonb"));
            $table->jsonb('condition_trace')->default(DB::raw("'{}'::jsonb"));

            // ── The money (R21.7, R21.9) ──
            //
            // Exact decimal in a named currency, never a float, and a basis that says what it
            // rests on. The CHECK below refuses an amount with no basis.
            $table->decimal('penalty_amount', 20, 6)->nullable();
            $table->string('penalty_currency', 3)->nullable();
            $table->string('penalty_basis', 16)->nullable();

            // What this costs the business beyond the penalty, where somebody has worked it out.
            $table->decimal('financial_impact', 20, 6)->nullable();
            $table->string('financial_impact_currency', 3)->nullable();

            /*
             * Why there is no figure, where there is none. An unavailable reason rather than a
             * zero (R21.9): a missing rate and a penalty of nothing are different facts, and the
             * module already has `Metric::unavailable` for exactly this distinction.
             */
            $table->string('amount_unavailable_reason', 64)->nullable();

            // ── The dates (R21.10) ──
            $table->date('detected_on');
            $table->date('statutory_deadline')->nullable();

            // ── Remediation (R21.11, R21.12) ──
            $table->string('remediation_state', 24)->default(RiskVocabulary::OPEN);
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remediation_plan')->nullable();

            /*
             * What has to be attached before this can close (R21.13). A list of document kinds the
             * owner or the rule names, stored rather than derived, because the list is part of
             * what the reviewer approved.
             */
            $table->jsonb('required_closure_documents')->default(DB::raw("'[]'::jsonb"));

            // Who closed it, when, and against which evidence set — R21.13's "the evidence they
            // saw", which is what makes a closure checkable a year later.
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->text('closure_note')->nullable();
            $table->string('closure_evidence_digest', 64)->nullable();

            // The system clock, kept apart from the legal one.
            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'determination', 'severity'], 'legal_risks_register_index');
            $table->index(['legal_entity_id', 'statutory_deadline'], 'legal_risks_deadline_index');
            $table->index('jurisdiction_id');

            // The composite the evidence table's foreign key needs, so its denormalised scope
            // column can never disagree with the risk's.
            $table->unique(['id', 'legal_entity_id'], 'legal_risks_id_entity_unique');
        });

        $this->check('legal_risks', 'legal_risks_severity_known', sprintf(
            'severity IN (%s)',
            self::quoted(RiskVocabulary::SEVERITIES),
        ));

        $this->check('legal_risks', 'legal_risks_likelihood_known', sprintf(
            'likelihood IN (%s)',
            self::quoted(RiskVocabulary::LIKELIHOODS),
        ));

        $this->check('legal_risks', 'legal_risks_determination_known', sprintf(
            'determination IN (%s)',
            self::quoted(RiskVocabulary::DETERMINATIONS),
        ));

        $this->check('legal_risks', 'legal_risks_remediation_state_known', sprintf(
            'remediation_state IN (%s)',
            self::quoted(RiskVocabulary::REMEDIATION_STATES),
        ));

        $this->check('legal_risks', 'legal_risks_provenance_known', <<<'SQL'
            provenance IN ('observed', 'asserted', 'ai_proposed', 'verified')
        SQL);

        $this->check('legal_risks', 'legal_risks_penalty_basis_known', sprintf(
            'penalty_basis IS NULL OR penalty_basis IN (%s)',
            self::quoted(RiskVocabulary::PENALTY_BASES),
        ));

        /*
         * §35, at the schema. An amount with nothing saying what it rests on is the exact shape of
         * a potential penalty presented as a liability — and a currency with no amount, or an
         * amount with no currency, is a figure nobody can read.
         */
        $this->check('legal_risks', 'legal_risks_a_penalty_says_what_it_rests_on', <<<'SQL'
            penalty_amount IS NULL
            OR (penalty_basis IS NOT NULL AND penalty_currency IS NOT NULL)
        SQL);

        $this->check('legal_risks', 'legal_risks_a_penalty_basis_has_an_amount', <<<'SQL'
            penalty_basis IS NULL OR penalty_amount IS NOT NULL
        SQL);

        $this->check('legal_risks', 'legal_risks_an_impact_has_a_currency', <<<'SQL'
            financial_impact IS NULL OR financial_impact_currency IS NOT NULL
        SQL);

        /*
         * R21.9: an unavailable reason instead of a zero. The other half of that is here — a
         * reason beside a figure is a contradiction, and whichever a reader believed would be the
         * wrong one half the time.
         */
        $this->check('legal_risks', 'legal_risks_a_reason_replaces_a_figure', <<<'SQL'
            amount_unavailable_reason IS NULL OR penalty_amount IS NULL
        SQL);

        // ── R21.8's three classes, each costing what it should ──
        //
        // An established risk names the person who attested and when. Without this the class means
        // nothing: anybody could write `established` and the register would read as reviewed.
        $this->check('legal_risks', 'legal_risks_an_established_risk_is_attested', <<<'SQL'
            determination = 'possible'
            OR (attested_by IS NOT NULL AND attested_at IS NOT NULL)
        SQL);

        // And a determined one names the authority's document as well.
        $this->check('legal_risks', 'legal_risks_a_determination_cites_its_document', <<<'SQL'
            determination <> 'determined'
            OR (determining_document IS NOT NULL AND btrim(determining_document) <> '')
        SQL);

        /*
         * §33: "AI reviewer roles are not human legal sign-off." A row whose provenance is a
         * model's proposal may be `possible` and nothing more — and the way past it is for a
         * person to record the risk themselves, which changes the provenance too.
         */
        $this->check('legal_risks', 'legal_risks_a_proposal_is_never_established', <<<'SQL'
            provenance <> 'ai_proposed' OR determination = 'possible'
        SQL);

        // A closed risk says who closed it and when. R21.13 asks for the evidence set as well,
        // which the registry supplies; this is the half a CHECK can see.
        $this->check('legal_risks', 'legal_risks_a_closure_is_attributed', sprintf(
            'remediation_state NOT IN (%s) OR (closed_by IS NOT NULL AND closed_at IS NOT NULL)',
            self::quoted(RiskVocabulary::CLOSED_STATES),
        ));

        $this->check('legal_risks', 'legal_risks_titles_are_not_blank', <<<'SQL'
            btrim(title) <> '' AND btrim(title_ar) <> ''
        SQL);

        // The deadline cannot precede the detection. A register whose dates run backwards is one
        // whose overdue count is meaningless.
        $this->check('legal_risks', 'legal_risks_dates_are_ordered', <<<'SQL'
            statutory_deadline IS NULL OR statutory_deadline >= detected_on
        SQL);

        /*
         * ── The evidence behind a risk (R21.6) ──
         *
         * Each item carries its hash and where it came from, so a reader a year later can tell
         * whether the document in front of them is the one the reviewer saw.
         */
        Schema::create('legal_risk_evidence', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('legal_risk_id');

            // Denormalised for the scope, made safe by the composite foreign key below — the same
            // pattern as the obligation's evidence and contributions.
            $table->unsignedBigInteger('legal_entity_id');

            $table->string('kind', 32);

            // What it points at: a document path, a transaction reference, a filing receipt.
            $table->string('reference', 255);
            $table->text('description')->nullable();

            /*
             * The hash of what was seen. R21.6 asks for it by name, and it is what makes an
             * evidence set checkable: a closure recorded against a digest can be re-verified
             * against the documents still attached.
             */
            $table->string('content_digest', 64)->nullable();

            // Where it came from — a person, a document store, Odoo, an authority's portal.
            $table->string('provenance', 32);

            // Which stored figures this risk affects, by their own identifiers. R21.6's second
            // half: a risk about a mis-stated VAT return should be able to name the return.
            $table->jsonb('affects')->default(DB::raw("'[]'::jsonb"));

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_risk_id', 'recorded_at']);
            $table->index('legal_entity_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_risk_evidence
            ADD CONSTRAINT legal_risk_evidence_risk_foreign
            FOREIGN KEY (legal_risk_id, legal_entity_id)
            REFERENCES legal_risks (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_risk_evidence', 'legal_risk_evidence_reference_is_not_blank', <<<'SQL'
            btrim(reference) <> ''
        SQL);

        $this->check('legal_risk_evidence', 'legal_risk_evidence_kind_known', <<<'SQL'
            kind IN ('document', 'transaction', 'filing_receipt', 'correspondence', 'calculation', 'external_reference')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_risk_evidence');
        Schema::dropIfExists('legal_risks');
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
