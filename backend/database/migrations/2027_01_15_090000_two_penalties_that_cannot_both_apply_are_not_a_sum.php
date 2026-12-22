<?php

declare(strict_types=1);

use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penalty exposure: a band where the rule gives one, and never a sum of alternatives — V4 §21, §35.
 *
 * M6a gave a risk one penalty amount with a basis saying what it rests on. Two of §4's requirements
 * need more than one amount, and both of them are about not publishing a figure nobody computed.
 *
 * ## R4.13 — a rule that states a band
 *
 * *"Publish Potential Penalty Exposure as an explicitly labelled estimate — a low/high range where
 * the rule gives one — naming the triggering obligation and the penalty rule version."*
 *
 * Statutes write penalties as bands: *"not less than 1,000 and not more than 5,000 dinars"*. Until
 * now such a rule had to be recorded as one number, and whichever number was chosen was a figure
 * the law does not state. `penalty_low` and `penalty_high` record the band the rule actually gives,
 * and the pair is exclusive with `penalty_amount` — a risk states a point or a band, never both,
 * because a row carrying both leaves a reader to guess which one the total used.
 *
 * `legal_obligation_id` is R4.13's other half: the obligation whose breach triggers the penalty. The
 * rule version was already on the row; the obligation was not, so an exposure figure could cite the
 * text it came from but not the duty it punishes.
 *
 * ## R4.14 — two rules that cannot both apply
 *
 * *"When two or more penalty rules cannot both apply, report the governing one (or the range they
 * bound) and never their sum; the mutual exclusion is declared on the rule records and the excluded
 * alternatives are listed in the figure's trace."*
 *
 * `penalty_exclusivity_group` is that declaration. Risks sharing a group within one legal entity
 * and jurisdiction are alternatives: at most one of them will ever be paid. A roll-up that adds
 * them produces a figure that is not merely wrong but unreachable — no sequence of events in the
 * world yields it. {@see PenaltyExposure} is what reads this column, and
 * `legal_rules.exclusivity_group` is where a pack declares it so that every risk a rule raises
 * inherits one.
 *
 * ## What a CHECK can hold here and what it cannot
 *
 * The ordering of the two bounds, the presence of a currency and a basis beside them, and §35's
 * line that an *imposed* penalty is never a band — an authority that imposed an amount imposed an
 * amount — are all decidable from one row, so they are constraints. Whether two rows genuinely
 * exclude one another is a judgement about law, which is why it is declared rather than derived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_risks', function (Blueprint $table): void {
            /*
             * The band a penalty rule gives, where it gives one. Same precision as
             * `penalty_amount` — decimal(20,6) — so a low, a high and a point amount are all the
             * same kind of number and no conversion happens on the way in or out.
             */
            $table->decimal('penalty_low', 20, 6)->nullable()->after('penalty_amount');
            $table->decimal('penalty_high', 20, 6)->nullable()->after('penalty_low');

            /*
             * The alternatives this penalty competes with. Nullable: most penalties compete with
             * nothing, and a default group would silently make every penalty in a jurisdiction an
             * alternative to every other.
             */
            $table->string('penalty_exclusivity_group', 64)->nullable()->after('penalty_basis');

            // R4.13's "naming the triggering obligation". Restricted: an obligation cited by an
            // exposure figure cannot be deleted out from under the citation.
            $table->foreignId('legal_obligation_id')
                ->nullable()
                ->after('legal_rule_version_id')
                ->constrained('legal_obligations')
                ->restrictOnDelete();
        });

        // The group is only ever read beside the entity, the jurisdiction and the basis, so the
        // index carries all four. A partial index: most rows declare no group.
        DB::statement(<<<'SQL'
            CREATE INDEX legal_risks_exclusivity_index
            ON legal_risks (legal_entity_id, jurisdiction_id, penalty_exclusivity_group)
            WHERE penalty_exclusivity_group IS NOT NULL
        SQL);

        // A band has two ends, in order. One end alone is not a band, and a high below its low is
        // a band written backwards — which would publish a negative width as an exposure.
        $this->check('legal_risks', 'legal_risks_a_band_has_two_ends_in_order', <<<'SQL'
            (penalty_low IS NULL) = (penalty_high IS NULL)
            AND (penalty_low IS NULL OR penalty_low <= penalty_high)
        SQL);

        // A point or a band, never both. A row carrying both leaves the reader to guess which the
        // total used, and the two answers differ.
        $this->check('legal_risks', 'legal_risks_a_penalty_is_a_point_or_a_band', <<<'SQL'
            penalty_amount IS NULL OR penalty_low IS NULL
        SQL);

        /*
         * A band rests on something and is stated in a currency, exactly as a point amount does —
         * the M6a constraint `legal_risks_a_penalty_says_what_it_rests_on` applies to
         * `penalty_amount` alone, and a band that slipped past it would be an unattributed figure.
         */
        $this->check('legal_risks', 'legal_risks_a_band_says_what_it_rests_on', <<<'SQL'
            penalty_low IS NULL
            OR (penalty_basis IS NOT NULL AND penalty_currency IS NOT NULL)
        SQL);

        /*
         * §35 at the schema, the strictest form of it. An authority that imposed a penalty imposed
         * a number; a band means nobody has decided. So `actual` and `confirmed` — the two bases
         * {@see RiskVocabulary::IMPOSED_BASES} and the agreed basis — cannot be bands, and the
         * roll-up's separation of imposed from potential can never be handed an unanswerable row.
         */
        $this->check('legal_risks', 'legal_risks_an_imposed_penalty_is_never_a_band', sprintf(
            'penalty_low IS NULL OR penalty_basis NOT IN (%s)',
            self::quoted([RiskVocabulary::IMPOSED, RiskVocabulary::AGREED]),
        ));

        /*
         * ── One M6a constraint has to learn about bands ──
         *
         * `legal_risks_a_penalty_basis_has_an_amount` reads "a basis with no `penalty_amount` is a
         * basis for nothing", which was true when a point amount was the only figure there was. A
         * band carries a basis and no `penalty_amount`, so the constraint refused every band ever
         * written — which is exactly what it should do until it knows bands exist. Replaced rather
         * than dropped: what it guards against, a basis attached to no figure at all, is still a
         * row claiming to rest on a rule while naming no amount.
         */
        DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT legal_risks_a_penalty_basis_has_an_amount');

        $this->check('legal_risks', 'legal_risks_a_penalty_basis_has_an_amount', <<<'SQL'
            penalty_basis IS NULL OR penalty_amount IS NOT NULL OR penalty_low IS NOT NULL
        SQL);

        // R21.9 again, for the band: a reason why there is no figure beside a figure is a
        // contradiction, and whichever a reader believed would be wrong half the time.
        $this->check('legal_risks', 'legal_risks_a_reason_replaces_a_band_too', <<<'SQL'
            amount_unavailable_reason IS NULL OR penalty_low IS NULL
        SQL);

        /*
         * ── Where a pack declares the exclusion (R4.14) ──
         *
         * "The mutual exclusion is declared on the rule records." A rule that raises penalties
         * carries the group, so every risk it raises inherits one and nobody has to remember to
         * type it. Nullable for the same reason as on the risk.
         */
        Schema::table('legal_rules', function (Blueprint $table): void {
            $table->string('exclusivity_group', 64)->nullable()->after('obligation_identity');
        });
    }

    public function down(): void
    {
        Schema::table('legal_rules', function (Blueprint $table): void {
            $table->dropColumn('exclusivity_group');
        });

        DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS legal_risks_a_penalty_basis_has_an_amount');
        foreach ([
            'legal_risks_a_band_has_two_ends_in_order',
            'legal_risks_a_penalty_is_a_point_or_a_band',
            'legal_risks_a_band_says_what_it_rests_on',
            'legal_risks_an_imposed_penalty_is_never_a_band',
            'legal_risks_a_reason_replaces_a_band_too',
        ] as $constraint) {
            DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        // The two ends of a band go with their columns, and what they rested on says nothing alone.
        DB::statement('UPDATE legal_risks SET penalty_basis = NULL WHERE penalty_amount IS NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE legal_risks
            ADD CONSTRAINT legal_risks_a_penalty_basis_has_an_amount
            CHECK (penalty_basis IS NULL OR penalty_amount IS NOT NULL)
        SQL);

        DB::statement('DROP INDEX IF EXISTS legal_risks_exclusivity_index');

        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->dropForeign(['legal_obligation_id']);
            $table->dropColumn([
                'penalty_low',
                'penalty_high',
                'penalty_exclusivity_group',
                'legal_obligation_id',
            ]);
        });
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
