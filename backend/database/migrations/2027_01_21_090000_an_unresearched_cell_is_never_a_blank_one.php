<?php

declare(strict_types=1);

use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Models\Jurisdiction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The comparison content, one row per jurisdiction per dimension — V4 §19 R19.4, R19.5, R19.10.
 *
 * *"Persist the comparison content per jurisdiction and dimension with, on every row: an as-of date,
 * the currency for money values, a low/high range where the figure is a range, the assumptions it
 * rests on in both languages, the applicability conditions it holds under, and a reference to the
 * legal source version it was taken from."*
 *
 * Seven things, and six of them are about not being believed too easily.
 *
 * ## The as-of date is NOT NULL, and that is the whole table
 *
 * A formation cost is a fact about a day. Published without one it is read as current, and a figure
 * two years stale looks on screen exactly like a figure from this morning — which is the one failure
 * §19 cannot afford, because the whole advisor exists to be acted on. So `as_of` is required on
 * every row, money or not: a residence rule has a date too, and the day it changed is the day the
 * cell stopped being true.
 *
 * ## A range, without a second money object
 *
 * R19.7 asks that a cost range be stated end to end rather than collapsed to a point. `amount_low`
 * and `amount_high` are how, and `Metric::range` — added for §21's penalty bands — is what carries
 * it to the client. No second money value object, which R19.7 says in as many words.
 *
 * ## Applicability, and why two cells may not be compared
 *
 * R19.10: a figure holds under conditions — an entity form, an activity, an ownership share,
 * mainland against free zone, a residence status. Two cells whose conditions DIFFER are not
 * comparable head to head, and a comparison that ranked them would be comparing a free-zone
 * formation cost against a mainland one and calling one cheaper. The conditions are stored so that
 * the engine can say so rather than guess.
 *
 * ## Source approval, and what `authoritative` means
 *
 * R19.5: a cell may be presented as authoritative only where the source version behind it is
 * accepted. A researched-but-unapproved value, a draft, or something a model proposed is LABELLED
 * with its status and excluded from the authoritative view — present, visible to whoever is doing
 * the research, and in no figure anybody acts on. `provenance` and the source version's own status
 * are what the engine reads; neither is restated as a flag here, because a flag and the status it
 * copies come to disagree.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expansion_facts', function (Blueprint $table): void {
            $table->id();

            // Restricted: a jurisdiction with comparison content is one an owner should be told
            // about before it goes, like every other record in this module.
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();

            $table->string('dimension', 48);

            /*
             * What the cell says, in both languages. A comparison half of whose cells are readable
             * is a comparison the owner cannot use in their own language — the rule this module has
             * applied since §9's first table.
             */
            $table->text('statement');
            $table->text('statement_ar');

            // ── The money half, for the dimensions whose shape is money ──
            $table->decimal('amount', 20, 6)->nullable();
            $table->decimal('amount_low', 20, 6)->nullable();
            $table->decimal('amount_high', 20, 6)->nullable();
            $table->string('currency', 3)->nullable();

            /*
             * Itemised, for R19.8's explainable total. A formation cost is a licence plus a
             * registration plus a notarisation, and a total with no items is a number nobody can
             * check — each item carries its own amount, currency and as-of date.
             */
            $table->jsonb('items')->default(DB::raw("'[]'::jsonb"));

            // ── The eligibility half, for the four dimensions answered against the profile ──
            $table->string('outcome', 24)->nullable();

            /** The share a `capped` outcome is capped at, as a percentage. */
            $table->decimal('cap_percent', 7, 4)->nullable();

            // ── What it rests on and what it holds under ──
            //
            // R19.4's assumptions in both languages, and R19.10's conditions. Both jsonb: an
            // assumption is a sentence and a condition is a key and a value, and neither is a
            // column anything filters on.
            $table->jsonb('assumptions')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('applicability')->default(DB::raw("'{}'::jsonb"));

            /*
             * R19.18: any cell may be marked as needing an expert, so the requirement is visible
             * per figure rather than once per screen. Default false, because a blanket true would
             * make the mark mean nothing — and forced true for anything a model proposed, which the
             * CHECK below is what guarantees.
             */
            $table->boolean('needs_expert_verification')->default(false);

            // ── Where it came from (R19.5) ──
            $table->foreignId('legal_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
            $table->string('source_locator', 255)->nullable();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();

            /** The same four provenances the rest of the module uses. A model's reading is a draft. */
            $table->string('provenance', 16);

            /*
             * The day this was true. NOT NULL, and the reason is the whole table: a figure with no
             * date reads as current, and a two-year-old formation cost looks exactly like this
             * morning's.
             */
            $table->date('as_of');

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            /*
             * One current row per jurisdiction per dimension. A second would make the comparison
             * ambiguous at exactly the point a reader is deciding something — and a correction is
             * an update with a new `as_of`, not a second row somebody has to choose between.
             */
            $table->unique(['jurisdiction_id', 'dimension'], 'expansion_facts_one_per_cell');
        });

        $this->check('expansion_facts', 'expansion_facts_dimension_known', sprintf(
            'dimension IN (%s)',
            self::quoted(ExpansionDimension::ALL),
        ));

        $this->check('expansion_facts', 'expansion_facts_outcome_known', sprintf(
            'outcome IS NULL OR outcome IN (%s)',
            self::quoted(ExpansionDimension::OUTCOMES),
        ));

        $this->check('expansion_facts', 'expansion_facts_provenance_known', <<<'SQL'
            provenance IN ('observed', 'asserted', 'ai_proposed', 'verified')
        SQL);

        $this->check('expansion_facts', 'expansion_facts_statements_are_not_blank', <<<'SQL'
            btrim(statement) <> '' AND btrim(statement_ar) <> ''
        SQL);

        /*
         * A band has two ends, in order, and is exclusive with a point amount — the same three rules
         * §21's penalty band follows, because they are the same arithmetic and a reader comparing a
         * penalty with a formation cost should not meet two different conventions.
         */
        $this->check('expansion_facts', 'expansion_facts_a_band_has_two_ends_in_order', <<<'SQL'
            (amount_low IS NULL) = (amount_high IS NULL)
            AND (amount_low IS NULL OR amount_low <= amount_high)
        SQL);

        $this->check('expansion_facts', 'expansion_facts_a_figure_is_a_point_or_a_band', <<<'SQL'
            amount IS NULL OR amount_low IS NULL
        SQL);

        // Money needs its unit. A figure with no currency is a number, and a number on a
        // cross-border comparison is the most misreadable thing this advisor could publish.
        $this->check('expansion_facts', 'expansion_facts_money_names_its_currency', <<<'SQL'
            (amount IS NULL AND amount_low IS NULL) OR currency IS NOT NULL
        SQL);

        // A cap is a share, and a share of more than everything is not one.
        $this->check('expansion_facts', 'expansion_facts_a_cap_is_a_share', <<<'SQL'
            cap_percent IS NULL OR (cap_percent > 0 AND cap_percent <= 100)
        SQL);

        /*
         * `capped` means capped AT something. Without the share the outcome says a restriction
         * exists and refuses to say what it is, which is worse than `unknown`: a reader acts on
         * "capped at 49%" and cannot act on "capped".
         */
        $this->check('expansion_facts', 'expansion_facts_a_cap_states_its_share', <<<'SQL'
            outcome <> 'capped' OR cap_percent IS NOT NULL
        SQL);

        /*
         * §33's line, in the one direction that is useful here. The flag says a figure NEEDS an
         * expert, not that one has looked — so a cell a model proposed must carry it, always. A
         * model may read a document and put a figure forward; nobody may act on that figure
         * without a person having checked it, and the flag is how the screen says so per figure
         * rather than once per page.
         */
        $this->check('expansion_facts', 'expansion_facts_a_proposal_needs_an_expert', <<<'SQL'
            provenance <> 'ai_proposed' OR needs_expert_verification = true
        SQL);

        /*
         * ── Jurisdictions whose coverage is not settled yield nothing (R19.6) ──
         *
         * A view rather than a column, because coverage lives on the jurisdiction and copying it
         * here would be a second copy of a fact that moves. §6's `verified`, `reviewed` and `active`
         * are the three that may contribute to a comparison; anything else — researched, draft,
         * unavailable, unsupported, unknown — yields `unknown` for every dimension and may not enter
         * a ranking, which is what the engine reads this to decide.
         */
        DB::statement(sprintf(<<<'SQL'
            CREATE VIEW expansion_comparable_jurisdictions AS
            SELECT id, code, name, name_ar, coverage_status
              FROM jurisdictions
             WHERE coverage_status IN (%s)
        SQL, self::quoted(['verified', 'reviewed', 'active'])));
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS expansion_comparable_jurisdictions');
        Schema::dropIfExists('expansion_facts');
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
