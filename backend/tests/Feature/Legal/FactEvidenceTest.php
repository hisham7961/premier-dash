<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\SetCompleteness;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the platform will and will not tell a rule about an entity.
 *
 * The question every test here asks is the same one §9 and §4 ask: when nobody has recorded the fact
 * a rule needs, does the platform say so, or does it answer anyway? A gap that comes back as a zero
 * is a rule answered `no` on evidence nobody supplied, and a compliance status built on it is the
 * fabricated clean bill the specification forbids.
 */
final class FactEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entity = null;

    private ?User $reader = null;

    #[Test]
    public function a_recorded_fact_answers_the_input_that_asks_for_it(): void
    {
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 42]);

        [$evidence, $gaps] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ]);

        self::assertSame(['staff' => 42], $evidence);
        self::assertSame([], $gaps);
    }

    #[Test]
    public function a_fact_nobody_recorded_is_an_absence_and_not_a_zero(): void
    {
        [$evidence, $gaps] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ]);

        // The distinction the whole class exists for. Zero employees and an unrecorded headcount are
        // different statements, and a threshold rule reading the first answers `no` where the truth
        // is `unknown`.
        self::assertSame([], $evidence);
        self::assertSame(['staff' => 'nobody_recorded_it'], $gaps);
        self::assertArrayNotHasKey('staff', $evidence);
    }

    #[Test]
    public function an_ai_proposal_does_not_answer_a_rule_that_decides_an_obligation(): void
    {
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 500], provenance: LegalFactKey::AI_PROPOSED);

        [$evidence, $gaps] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ]);

        // §7 keeps a proposal apart from a verified fact. The separation is worth nothing if the
        // engine reads both, so a reading an AI produced cannot put an entity under a duty — or take
        // it out of one.
        self::assertSame([], $evidence);
        self::assertSame(['staff' => 'nobody_recorded_it'], $gaps);
    }

    #[Test]
    public function a_proposal_a_person_verified_is_read_like_any_other_fact(): void
    {
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 12], provenance: LegalFactKey::VERIFIED);

        [$evidence, $gaps] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ]);

        // The gate is review, not provenance for its own sake. Were it otherwise, verifying a
        // proposal would achieve nothing and nobody would bother.
        self::assertSame(['staff' => 12], $evidence);
        self::assertSame([], $gaps);
    }

    #[Test]
    public function a_fact_outside_its_dates_does_not_answer_today(): void
    {
        $this->fact(
            LegalFactKey::EMPLOYEE_COUNT,
            ['count' => 9],
            from: '2024-01-01',
            to: '2024-12-31',
        );

        [$evidence, $gaps] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ], CarbonImmutable::parse('2026-06-01'));

        self::assertSame(['staff' => 'nobody_recorded_it'], $gaps);

        // And the same fact answers a date inside its window, which is what makes re-running the
        // engine for a past period give the answer it gave then.
        [$then] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ], CarbonImmutable::parse('2024-06-01'));

        self::assertSame(['staff' => 9], $then);
    }

    #[Test]
    public function a_derived_figure_that_does_not_say_which_figure_it_means_is_a_named_gap(): void
    {
        [$evidence, $gaps] = $this->gather([
            'turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'period' => 'rolling_12_months',
            ],
        ]);

        // M4d computes these, and names which figure it computed. A rule that declares a derived
        // input without a `derived_key` was storable before the catalogue existed, and matching
        // on the author's variable name instead would make a pack's figures depend on its
        // spelling — so the gap says what is missing rather than guessing what `turnover_12m`
        // was meant to add up.
        self::assertSame([], $evidence);
        self::assertSame(['turnover_12m' => 'the_rule_does_not_say_which_figure_it_means'], $gaps);
    }

    #[Test]
    public function a_derived_figure_that_names_no_window_is_a_different_gap(): void
    {
        [$evidence, $gaps] = $this->gather([
            'turnover_12m' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_DERIVED,
                'unit' => 'currency:AED',
                'derived_key' => DerivedFigure::TURNOVER,
            ],
        ]);

        // "Turnover" without a window is not a figure, and a threshold decided over a window
        // nobody chose is an obligation asserted on the wrong day.
        self::assertSame([], $evidence);
        self::assertSame(['turnover_12m' => 'the_rule_does_not_say_over_what_window'], $gaps);
    }

    #[Test]
    public function a_supplied_input_comes_from_the_caller_and_is_named_when_it_does_not(): void
    {
        $declared = [
            'assumed_turnover' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_SUPPLIED,
                'unit' => 'currency:AED',
            ],
        ];

        [$with] = $this->gather($declared, supplied: [
            'assumed_turnover' => ['value' => '400000', 'unit' => 'currency:AED'],
        ]);

        self::assertSame(['assumed_turnover' => ['value' => '400000', 'unit' => 'currency:AED']], $with);

        [, $without] = $this->gather($declared);

        self::assertSame(['assumed_turnover' => 'nobody_supplied_it'], $without);
    }

    #[Test]
    public function several_rows_in_force_do_not_become_one_arbitrary_answer(): void
    {
        $this->fact(LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'DE'], provenance: LegalFactKey::VERIFIED);
        $this->fact(LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'FR'], provenance: LegalFactKey::VERIFIED);

        [$evidence, $gaps] = $this->gather([
            'sells_to' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::CUSTOMER_COUNTRY,
            ],
        ]);

        // Answering from the newest row would let "do you sell to Germany?" come back `no` because
        // Germany happened to be recorded first. Unknown is the honest answer, and the engine writes
        // it as unknown rather than leaving the obligation out.
        self::assertSame([], $evidence);
        self::assertSame(['sells_to' => 'the_entity_has_several_and_the_rule_reads_one'], $gaps);
    }

    #[Test]
    public function one_row_in_force_is_not_ambiguous_and_does_answer(): void
    {
        $this->fact(LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'de'], provenance: LegalFactKey::VERIFIED);

        [$evidence, $gaps] = $this->gather([
            'sells_to' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::CUSTOMER_COUNTRY,
            ],
        ]);

        // Upper-cased, because ISO-3166 is canonically upper-case and the evaluator compares country
        // codes case-insensitively anyway — normalising here means the stored trace reads the way a
        // person writes it.
        self::assertSame(['sells_to' => 'DE'], $evidence);
        self::assertSame([], $gaps);
    }

    #[Test]
    public function a_kind_that_records_one_row_per_thing_answers_how_many(): void
    {
        $this->fact(LegalFactKey::SHAREHOLDER, ['name' => 'A', 'percentage' => '50']);
        $this->fact(LegalFactKey::SHAREHOLDER, ['name' => 'B', 'percentage' => '30']);
        $this->fact(LegalFactKey::SHAREHOLDER, ['name' => 'C', 'percentage' => '20']);

        [$evidence, $gaps] = $this->gather([
            'holders' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ],
        ]);

        self::assertSame(['holders' => 3], $evidence);
        self::assertSame([], $gaps);
    }

    #[Test]
    public function a_kind_that_records_one_state_over_time_is_not_counted_by_its_revisions(): void
    {
        $this->fact(LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'standard']);
        $this->fact(LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'exempt']);

        [$evidence, $gaps] = $this->gather([
            'how_many' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::TAX_CLASSIFICATION,
            ],
        ]);

        // "Two tax classifications" is not a fact about anything. Counting rows of a kind that
        // records one state over time would count how often somebody corrected it.
        self::assertSame([], $evidence);
        self::assertSame(['how_many' => 'the_recorded_fact_does_not_answer_this_input'], $gaps);

        // And the newest in force is what it does answer.
        [$latest] = $this->gather([
            'classification' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::TAX_CLASSIFICATION,
            ],
        ]);

        self::assertSame(['classification' => 'exempt'], $latest);
    }

    #[Test]
    public function a_percentage_answers_a_percent_input_and_nothing_else(): void
    {
        $this->fact(LegalFactKey::SHAREHOLDER, ['name' => 'Sole holder', 'percentage' => '51.5']);

        [$percent, $noGaps] = $this->gather([
            'holding' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
                'unit' => 'percent',
            ],
        ]);

        self::assertSame(['holding' => ['value' => '51.5', 'unit' => 'percent']], $percent);
        self::assertSame([], $noGaps);

        // The same field asked for in dirhams is not converted, scaled or assumed. No fact kind in
        // the catalogue records a currency amount at all.
        [$money, $gaps] = $this->gather([
            'holding' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
                'unit' => 'currency:AED',
            ],
        ]);

        self::assertSame([], $money);
        self::assertSame(['holding' => 'no_recorded_fact_states_this_unit'], $gaps);
    }

    #[Test]
    public function a_figure_stored_as_a_float_is_refused_rather_than_rounded(): void
    {
        // A JSON number without a decimal string behind it. `51.1` cannot be represented exactly in
        // binary floating point, and a shareholding compared against a 51% control threshold is
        // precisely where that matters.
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => 'Floaty', 'percentage' => 51.1],
            'provenance' => LegalFactKey::OBSERVED,
            'effective_from' => '2026-01-01',
            'recorded_at' => now(),
        ]);

        [$evidence, $gaps] = $this->gather([
            'holding' => [
                'type' => RuleInputs::DECIMAL,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
                'unit' => 'percent',
            ],
        ]);

        self::assertSame([], $evidence);
        self::assertSame(['holding' => 'the_recorded_figure_is_not_exact'], $gaps);
    }

    #[Test]
    public function a_fact_that_does_not_carry_the_field_an_input_needs_says_so_separately(): void
    {
        // The catalogue makes `code` optional on an activity, so this is a real shape, not a broken
        // one. The rule still cannot be answered, and the reason has to tell them apart: one is a gap
        // in the record, the other a gap in what was recorded.
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'General trading'], provenance: LegalFactKey::VERIFIED);

        [, $gaps] = $this->gather([
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
            ],
        ]);

        self::assertSame(['activity' => 'the_recorded_fact_does_not_answer_this_input'], $gaps);
    }

    #[Test]
    public function a_type_no_fact_of_that_kind_can_answer_is_named_as_such(): void
    {
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 3]);

        [, $gaps] = $this->gather([
            'when' => [
                'type' => RuleInputs::DATE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ]);

        // A headcount is not a date, and no amount of recording headcounts will make it one. Kept
        // apart from a missing field so a screen can say "this rule cannot be answered from this
        // fact" rather than asking somebody to go and record something impossible.
        self::assertSame(['when' => 'no_recorded_fact_answers_this_type'], $gaps);
    }

    #[Test]
    public function an_input_naming_a_fact_key_nobody_declared_does_not_abort_the_evaluation(): void
    {
        // The registry refuses this shape, so it can only arrive by a row changed outside it. One
        // corrupted input should make one obligation unknown, not throw and leave the entity with no
        // obligations evaluated at all.
        [, $gaps] = $this->gather([
            'invented' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => $this->undeclaredKey(),
            ],
        ]);

        self::assertSame(['invented' => 'input_declares_no_known_fact_key'], $gaps);
    }

    #[Test]
    public function the_gathered_evidence_makes_the_evaluator_answer_unknown_rather_than_no(): void
    {
        // The end-to-end claim, because every assertion above is only worth something if the verdict
        // comes out the way they imply. A threshold rule with nothing behind its input must answer
        // `unknown` and name what is missing — not `no`, which would read as "below the threshold".
        $expression = ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]];
        $declared = [
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ];

        [$evidence] = $this->gather($declared);
        $verdict = RuleEvaluator::evaluate($expression, $declared, $evidence);

        self::assertTrue($verdict->isUnknown(), 'an unanswered threshold came back as a decision');
        self::assertFalse($verdict->isNo());
        self::assertSame(['staff'], $verdict->missing);

        // And with the fact recorded it answers for real, in both directions.
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 50]);
        [$answered] = $this->gather($declared);

        self::assertTrue(
            RuleEvaluator::evaluate($expression, $declared, $answered)->isYes(),
        );
    }

    /**
     * A fact key the catalogue does not declare, assembled rather than written out.
     *
     * `LegalBoundaryTest` scans the whole tree for `'fact_key' => '...'` and fails on any key that is
     * not in the catalogue — the guard that catches a typo in real code, where the fact would be
     * written under a name nothing can read back. Writing one out here on purpose would break that
     * guard for everybody, so the key is built, and asserted undeclared so this test stops being
     * about anything the day somebody declares it.
     */
    private function undeclaredKey(): string
    {
        $key = implode('_', ['moon', 'phase']);

        self::assertFalse(LegalFactKey::exists($key), 'the key this test needs to be unknown is declared');

        return $key;
    }

    /**
     * @param  array<string, mixed>  $declared
     * @param  array<string, mixed>  $supplied
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function gather(array $declared, ?CarbonImmutable $asOf = null, array $supplied = []): array
    {
        return FactEvidence::gather(
            $this->entity(),
            $declared,
            $asOf ?? CarbonImmutable::parse('2026-12-20'),
            $supplied,
        );
    }

    // ------------------------------------- §15: what a legal conclusion may rest on

    #[Test]
    public function an_activity_the_owner_claimed_and_nobody_verified_is_not_an_answer(): void
    {
        // R15.7. An owner typing "cosmetics importer" into onboarding is worth recording and is not
        // a finding. A cosmetics obligation derived from it would be an obligation resting on a
        // sentence somebody typed, with nothing on screen saying so.
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::ASSERTED,
        );

        [$evidence, $gaps] = $this->gather([
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
            ],
        ]);

        self::assertSame([], $evidence);
        self::assertSame(['activity' => 'recorded_but_not_verified'], $gaps);
    }

    #[Test]
    public function an_observed_activity_is_still_not_a_verified_one(): void
    {
        // `observed` is the ordinary standard everywhere else in this file and is not enough here.
        // §15 asks for verified activity and market facts by name, and "we saw this in the mirror"
        // is not somebody checking it against the licence.
        $this->fact(LegalFactKey::MARKET, ['country' => 'SA'], provenance: LegalFactKey::OBSERVED);

        [, $gaps] = $this->gather([
            'market' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::MARKET,
            ],
        ]);

        self::assertSame(['market' => 'recorded_but_not_verified'], $gaps);
    }

    #[Test]
    public function one_unverified_activity_is_left_out_of_the_set_and_no_rule_answers_no_because_of_it(): void
    {
        /*
         * The half-verified case. What was checked still counts, so an unchecked claim does not take
         * away what the confirmed activities bring; and "is any of these a cosmetics activity?"
         * comes back unknown rather than **no**, which would have been reached by ignoring what the
         * owner told us — §9's forbidden conversion of unknown into not-applicable.
         */
        $this->fact(
            LegalFactKey::LICENSED_ACTIVITY,
            ['label' => 'General trading', 'code' => 'trading'],
            provenance: LegalFactKey::VERIFIED,
        );
        $this->fact(
            LegalFactKey::LICENSED_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::ASSERTED,
        );

        $declared = [
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
        ];
        [$evidence, $gaps] = $this->gather($declared);

        self::assertSame(['trading'], $evidence['activities']['members']);
        self::assertSame(['activities' => 'recorded_but_not_verified'], $gaps);

        $asked = static fn (string $activity) => RuleEvaluator::evaluate(
            ['any_in' => ['input' => 'activities', 'values' => [$activity]]], $declared, $evidence,
        );
        self::assertTrue($asked('trading')->isYes());
        self::assertTrue($asked('cosmetics')->isUnknown());

        // The claim could settle the second question and has nothing to add to the first.
        self::assertSame([], FactEvidence::outstanding($asked('trading'), $gaps, $evidence));
        self::assertSame($gaps, FactEvidence::outstanding($asked('cosmetics'), $gaps, $evidence));

        // A rule that reads one value has no way to say that there may be another, so it gets none.
        unset($declared['activities']['reads']);
        self::assertSame([[], $gaps], $this->gather($declared));
    }

    #[Test]
    public function nothing_recorded_and_nothing_verified_are_different_gaps(): void
    {
        // One sends a reader to onboarding, the other to the person who can check the licence.
        // Collapsing them would hide work that is nearly done behind work that has not started.
        [, $nothing] = $this->gather([
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
            ],
        ]);

        self::assertSame(['activity' => 'nobody_recorded_it'], $nothing);
    }

    #[Test]
    public function a_proposal_alone_is_not_something_awaiting_verification(): void
    {
        /*
         * §7 keeps the AI's extractions out of every engine read, and that holds for this reason
         * too. "Recorded, awaiting verification" would send a reader looking for the person who
         * recorded it, and there is none: a model read a PDF. The honest answer is that nobody
         * recorded it, which is what the review queue is for.
         */
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Guessed from a PDF', 'code' => 'cosmetics'],
            provenance: LegalFactKey::AI_PROPOSED,
        );

        [, $gaps] = $this->gather([
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
            ],
        ]);

        self::assertSame(['activity' => 'nobody_recorded_it'], $gaps);
    }

    #[Test]
    public function an_administrative_fact_is_not_held_to_verification(): void
    {
        /*
         * The other side of the line, and the reason it is drawn where it is. An employee count or
         * a fiscal period is an administrative fact about the entity rather than a claim about its
         * legal character; holding every kind to verification would make almost every obligation
         * unknown for almost every entity, which is a different kind of dishonesty.
         */
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 42], provenance: LegalFactKey::ASSERTED);

        [$evidence, $gaps] = $this->gather([
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ]);

        self::assertSame(['staff' => 42], $evidence);
        self::assertSame([], $gaps);
    }

    #[Test]
    public function a_claim_that_has_since_been_verified_answers(): void
    {
        // The gate is verification, not permanence. An activity asserted in onboarding and checked
        // by a person afterwards is a verified activity, and the obligation it brings in is owed.
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'Cosmetics import', 'code' => 'cosmetics'],
            provenance: LegalFactKey::VERIFIED,
        );

        [$evidence, $gaps] = $this->gather([
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
            ],
        ]);

        self::assertSame(['activity' => 'cosmetics'], $evidence);
        self::assertSame([], $gaps);
    }

    // ------------------------------------------------------------------ read as a set

    #[Test]
    public function a_multi_row_kind_read_as_a_set_answers_with_every_row_in_force(): void
    {
        // The question that had no expression in this grammar at all. A scalar read of these three
        // rows answers `the_entity_has_several_and_the_rule_reads_one`, which is right — the
        // alternative is picking one — and left "is any of this entity's activities in Schedule 2?"
        // unwritable.
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Retail trade', 'code' => 'retail'], provenance: LegalFactKey::VERIFIED);
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Freight forwarding', 'code' => 'logistics'], provenance: LegalFactKey::VERIFIED);
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Date farming', 'code' => 'farming'], provenance: LegalFactKey::VERIFIED);

        [$evidence, $gaps] = $this->gather([
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
        ]);

        self::assertSame([], $gaps);

        // Projected through `code`, the same field the scalar read uses, and never through `label`:
        // comparing a free-text label is the assumed classification §7 forbids.
        self::assertSame(
            ['farming', 'logistics', 'retail'],
            collect($evidence['activities']['members'])->sort()->values()->all(),
        );

        // And the claim is the only one a recorded fact can carry. Nothing in `legal_entity_facts`
        // can say more: `effective_to` and `superseded_by_id` close a row, `verified_by` attests a
        // row, and no column anywhere attests a list.
        self::assertSame(
            SetCompleteness::THE_RECORD_IS_OPEN,
            $evidence['activities']['completeness'],
        );
    }

    #[Test]
    public function a_set_read_as_of_a_past_date_is_the_record_as_it_stood(): void
    {
        // The reason `->current()` is NOT composed into `factsFor()` for the set read. Supersession
        // closes a row by writing `effective_to`; narrowing by `superseded_by_id is null` as well
        // would drop, for a past date, exactly the row that was in force then — §9's "preserve
        // obligations already filed under historical versions" broken for every fact read.
        // Superseded the way `LegalEntityDirectory::recordFact()` supersedes: `superseded_by_id`
        // AND `effective_to`, in one update. A fixture that writes only the date passes whether or
        // not `->current()` is composed into the query, so it asserts the right answer while
        // proving nothing — which is what the negative check for this test found.
        $closed = $this->fact(LegalFactKey::MARKET, ['country' => 'AE'], from: '2026-01-01', provenance: LegalFactKey::VERIFIED);
        $opened = $this->fact(LegalFactKey::MARKET, ['country' => 'SA'], from: '2026-07-01', provenance: LegalFactKey::VERIFIED);

        LegalEntityFact::query()->withoutLegalEntityScope()->whereKey($closed->id)->update([
            'superseded_by_id' => $opened->id,
            'effective_to' => '2026-06-30',
        ]);

        $declared = [
            'markets' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::MARKET,
                'reads' => RuleInputs::READS_SET,
            ],
        ];

        [$then] = $this->gather($declared, CarbonImmutable::parse('2026-03-01'));
        self::assertSame(['AE'], $then['markets']['members']);

        [$now] = $this->gather($declared, CarbonImmutable::parse('2026-12-20'));
        self::assertSame(['SA'], $now['markets']['members']);
    }

    #[Test]
    public function an_entity_with_nothing_recorded_has_no_set_rather_than_an_empty_one(): void
    {
        // Kept apart deliberately. "Nobody recorded any activity" is a gap in the record; an empty
        // set would be a claim that this entity carries on none, which nobody made.
        [$evidence, $gaps] = $this->gather([
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
        ]);

        self::assertSame([], $evidence);
        self::assertSame(['activities' => 'nobody_recorded_it'], $gaps);
    }

    #[Test]
    public function a_row_that_does_not_carry_the_field_is_left_out_of_the_set_and_named(): void
    {
        // An activity recorded by name only, with no code a rule could compare. The set is open
        // either way, so the coded one may establish a duty and nothing may rule one out.
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Retail trade', 'code' => 'retail'], provenance: LegalFactKey::VERIFIED);
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Something nobody coded'], provenance: LegalFactKey::VERIFIED);

        [$evidence, $gaps] = $this->gather([
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
        ]);

        self::assertSame(['retail'], $evidence['activities']['members']);
        self::assertSame(['activities' => 'the_recorded_fact_does_not_answer_this_input'], $gaps);
    }

    #[Test]
    public function a_proposal_is_not_in_the_set_until_somebody_verifies_it(): void
    {
        // `authoritative()` unchanged on the set read. §7 keeps a proposal apart from a verified
        // fact, and the whole value of that separation is lost if a set reads both — a model's
        // extraction would silently become a member a statutory test is decided on.
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Retail trade', 'code' => 'retail'], provenance: LegalFactKey::VERIFIED);
        $this->fact(
            LegalFactKey::LICENSED_ACTIVITY,
            ['label' => 'Guessed from a PDF', 'code' => 'logistics'],
            provenance: LegalFactKey::AI_PROPOSED,
        );

        [$evidence] = $this->gather([
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
        ]);

        self::assertSame(['retail'], $evidence['activities']['members']);
    }

    #[Test]
    public function a_fact_sourced_set_never_decides_a_rule_the_open_way(): void
    {
        // The end-to-end property, through the real gatherer and the real evaluator: no arrangement
        // of recorded facts makes `any_in` answer no or `all_in` answer yes, because no recorded
        // fact can carry the claim either of those answers rests on.
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Date farming', 'code' => 'farming'], provenance: LegalFactKey::VERIFIED);

        $declared = [
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
        ];

        [$evidence] = $this->gather($declared);

        // Nothing we hold is in the list, and the answer is still not `no`.
        self::assertSame(RuleEvaluator::UNKNOWN, RuleEvaluator::evaluate(
            ['any_in' => ['input' => 'activities', 'values' => ['retail', 'logistics']]],
            $declared,
            $evidence,
        )->answer);

        // Everything we hold is in the list, and the answer is still not `yes`.
        self::assertSame(RuleEvaluator::UNKNOWN, RuleEvaluator::evaluate(
            ['all_in' => ['input' => 'activities', 'values' => ['farming']]],
            $declared,
            $evidence,
        )->answer);

        // The two directions that are sound from what we hold alone are given, in full.
        self::assertSame(RuleEvaluator::YES, RuleEvaluator::evaluate(
            ['any_in' => ['input' => 'activities', 'values' => ['farming']]],
            $declared,
            $evidence,
        )->answer);

        self::assertSame(RuleEvaluator::NO, RuleEvaluator::evaluate(
            ['all_in' => ['input' => 'activities', 'values' => ['retail']]],
            $declared,
            $evidence,
        )->answer);
    }

    /** @param  array<string, mixed>  $value */
    private function fact(
        string $key,
        array $value,
        string $provenance = LegalFactKey::OBSERVED,
        string $from = '2026-01-01',
        ?string $to = null,
    ): LegalEntityFact {
        // Resolved first and on its own line, because it is what creates `$this->reader`, and the
        // attribution below reads that. Leaving it to the order of evaluation inside an array
        // literal is how this fixture silently stopped attributing anything once.
        $entity = $this->entity();

        // `legal_entity_facts_verified_is_attributed` refuses a verified fact that names nobody, and
        // rightly: "somebody checked this" with no somebody is the claim §7's provenance exists to
        // stop. The fixture satisfies it rather than working around it.
        $attribution = $provenance === LegalFactKey::VERIFIED
            ? ['verified_by' => $this->reader?->id, 'verified_at' => now()]
            : [];

        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => $provenance,
            'effective_from' => $from,
            'effective_to' => $to,
            'recorded_at' => now(),
            ...$attribution,
        ]);

        return $fact;
    }

    /**
     * One entity the reader actually holds, with the scope resolved for them.
     *
     * Read through the scope, not around it: these tests prove that a granted reader sees their own
     * entity's facts, which is also the shape a simulator in a request has.
     */
    private function entity(): LegalEntity
    {
        if ($this->entity instanceof LegalEntity) {
            return $this->entity;
        }

        $this->seedPermissions();
        $this->reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Evidence Fixture FZ-LLC',
            'country_code' => 'AE',
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->reader->id,
            'legal_entity_id' => $entity->id,
        ]);

        app(CompanyContext::class)->resolve($this->reader);
        app(LegalEntityContext::class)->resolve($this->reader);

        return $this->entity = $entity;
    }
}
