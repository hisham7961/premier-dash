<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ApplicabilityMatrix;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Models\Jurisdiction;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalObligationException;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * Which activity and which market a duty comes from, and what happens when either of them stops.
 */
final class ActivitiesAndMarketsTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    #[Test]
    public function an_obligation_names_the_activity_its_rule_asks_for_and_not_another_the_business_does(): void
    {
        $this->activeFilingRule(['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]]);

        // Sorted first, and nothing to do with the rule.
        $this->does('advertising');
        $this->does('cosmetics');

        $this->scan();

        self::assertSame('yes', $this->only()->applicability);
        self::assertSame(['cosmetics'], $this->only()->contributions()->pluck('activity_code')->all());
    }

    #[Test]
    public function several_activities_come_to_the_union_of_what_each_one_brings(): void
    {
        $this->activeFilingRules([
            $this->filing('everybody', ['always' => true]),
            $this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]]),
            $this->filing('logistics', ['any_in' => ['input' => 'activities', 'values' => ['logistics', 'trading']]]),
            $this->filing('hosting', ['any_in' => ['input' => 'activities', 'values' => ['hosting']]]),
        ]);

        $this->does('cosmetics');
        $this->does('logistics');
        $this->scan();

        $brought = $this->obligations()->with('contributions')->get()->mapWithKeys(
            static fn (LegalObligation $row): array => [
                $row->obligation_key => [$row->applicability, $row->contributions->first()?->activity_code],
            ],
        )->all();

        ksort($brought);

        self::assertSame([
            'value_added_tax:filing.cosmetics' => ['yes', 'cosmetics'],
            'value_added_tax:filing.everybody' => ['yes', ''],
            // Not "no": the record of what a business does is never known to be complete.
            'value_added_tax:filing.hosting' => ['unknown', 'hosting'],
            'value_added_tax:filing.logistics' => ['yes', 'logistics'],
        ], $brought);

        $matrix = app(ApplicabilityMatrix::class)->rows([$this->entity()->id]);

        self::assertSame(['', 'cosmetics', 'hosting', 'logistics'], array_column($matrix, 'activity_code'));
        self::assertSame([1, 1, 0, 1], array_map(static fn (array $row): int => $row['counts']['yes'], $matrix));
        self::assertSame([0, 0, 1, 0], array_map(static fn (array $row): int => $row['counts']['unknown'], $matrix));
    }

    #[Test]
    public function an_activity_nobody_confirmed_takes_nothing_away_from_the_confirmed_ones(): void
    {
        $this->activeFilingRules([
            $this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]]),
            $this->filing('hosting', ['any_in' => ['input' => 'activities', 'values' => ['hosting']]]),
        ]);
        $this->does('cosmetics');
        $this->fact(LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Hosting', 'code' => 'hosting'], provenance: LegalFactKey::ASSERTED);
        $this->scan();

        $said = $this->obligations()->get()->mapWithKeys(static fn (LegalObligation $row): array => [
            $row->obligation_key => [$row->applicability, $row->applicability_reason['gaps']],
        ])->all();
        ksort($said);

        self::assertSame([
            'value_added_tax:filing.cosmetics' => ['yes', []],
            'value_added_tax:filing.hosting' => ['unknown', ['activities' => 'recorded_but_not_verified']],
        ], $said);
    }

    #[Test]
    public function a_rule_says_which_activities_it_asks_for_and_which_it_leaves_out(): void
    {
        $asks = fn (array $expression): array => [
            RuleReach::activities($version = new LegalRuleVersion(['expression' => $expression, 'inputs' => self::inputsFor($expression)])),
            RuleReach::activitiesLeftOut($version),
            RuleReach::asksAboutActivity($version),
        ];

        self::assertSame([[], [], false], $asks(['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 5]]));
        self::assertSame([['cosmetics', 'trading'], [], true], $asks(['any' => [
            ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'trading']],
            ['any_in' => ['input' => 'activities', 'values' => ['cosmetics', 'trading']]],
        ]]));
        self::assertSame([[], ['trading'], true], $asks(['not' => ['any_in' => ['input' => 'activities', 'values' => ['trading']]]]));
        self::assertSame([['retail'], ['trading'], true], $asks(['all' => [
            ['compare' => ['input' => 'activity', 'op' => '!=', 'value' => 'trading']],
            ['not' => ['compare' => ['input' => 'activity', 'op' => '!=', 'value' => 'retail']]],
            ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 5]],
        ]]));
    }

    #[Test]
    public function a_duty_ends_with_the_activity_that_brought_it(): void
    {
        $this->activeFilingRule(['in' => ['input' => 'activity', 'values' => ['cosmetics', 'trading']]]);

        $trading = $this->does('trading', from: '2026-01-01');
        $this->scan();
        self::assertSame(['yes', 'trading'], array_values($this->only()->contributions()->sole()->only(['applicability', 'activity_code'])));

        // The business stopped, and does something else now. Yesterday's line said `yes` under the
        // old activity, and must not go on deciding the obligation from there.
        $this->stopped($trading, '2026-12-10');
        $this->does('warehousing', from: '2026-12-11');
        $this->scan();

        $line = $this->only()->contributions()->sole();

        self::assertSame(['no', 'cosmetics'], [$line->applicability, $line->activity_code]);
        self::assertSame('no', $this->only()->applicability);
        self::assertSame(LegalObligation::NOT_APPLICABLE, $this->only()->compliance_status);
    }

    #[Test]
    public function a_business_that_changed_in_the_middle_of_the_year_answers_for_each_half_as_it_was(): void
    {
        $this->activeFilingRules([
            $this->filing('cosmetics', ['in' => ['input' => 'activity', 'values' => ['cosmetics']]]),
            $this->filing('trading', ['in' => ['input' => 'activity', 'values' => ['trading']]]),
        ]);
        $cosmetics = $this->does('cosmetics');
        $third = CarbonImmutable::parse('2026-08-15');
        $this->engine()->evaluateEntity($this->entity(), $third);

        // One return of the third quarter was sent in before anybody reclassified the business.
        $filed = $this->obligations()->where('obligation_key', 'value_added_tax:filing.cosmetics')->sole();
        $filed->forceFill(['lifecycle_state' => LegalObligation::SUBMITTED])->save();

        [$trading, $problems] = app(LegalEntityContext::class)->runOnly((int) $this->entity()->id, fn (): array => app(FactRegister::class)->record(
            (int) $this->entity()->id, LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Trading', 'code' => 'trading'],
            new Statement('2026-10-01', LegalFactKey::VERIFIED, 'An example inspection report.'), $this->curator(), replaces: (int) $cosmetics->id,
        ));
        self::assertSame([], $problems);

        // What it was is not written over: it ends the day before, and names what took its place.
        self::assertSame(
            [['cosmetics', '2026-01-01', '2026-09-30', (int) $trading->id], ['trading', '2026-10-01', null, null]],
            LegalEntityFact::query()->withoutLegalEntityScope()->ofKind(LegalFactKey::ACTUAL_ACTIVITY)->orderBy('effective_from')->get()
                ->map(static fn (LegalEntityFact $fact): array => [
                    $fact->value['code'], $fact->effective_from->toDateString(), $fact->effective_to?->toDateString(), $fact->superseded_by_id,
                ])->all(),
        );

        // The fourth quarter is asked with the new one, and the third again with the old one.
        $this->scan();
        $this->engine()->evaluateEntity($this->entity(), $third);

        self::assertSame([
            '2026-Q3 filing.cosmetics' => 'yes',
            '2026-Q3 filing.trading' => 'no',
            '2026-Q4 filing.cosmetics' => 'no',
            '2026-Q4 filing.trading' => 'yes',
        ], $this->obligations()->get()->mapWithKeys(static fn (LegalObligation $duty): array => [
            $duty->period_key.' '.str_replace('value_added_tax:', '', $duty->obligation_key) => $duty->applicability,
        ])->sortKeys()->all());

        // What was sent in keeps the activity it was sent in for, and its answer can still be worked out.
        $filed->refresh();
        self::assertSame([LegalObligation::SUBMITTED, ['cosmetics']], [$filed->lifecycle_state, $filed->contributions()->pluck('activity_code')->all()]);
        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->where('legal_obligation_id', $filed->id)->orderBy('sequence')->get();
        self::assertSame(EvaluationReplay::SAME, app(EvaluationReplay::class)->replay($kept->last())['verdict']);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function howAnExemptionStops(): iterable
    {
        yield 'the activity stopped and another took its place' => ['another', LegalObligationException::NO_LONGER_APPLIES];
        yield 'the activity stopped and nothing is recorded now' => ['nothing', LegalObligationException::CANNOT_BE_CONFIRMED];
        yield 'the rule that exempted it ran out' => ['lapsed', LegalObligationException::RULE_NOT_IN_FORCE];
    }

    #[Test]
    #[DataProvider('howAnExemptionStops')]
    public function an_exemption_ends_when_what_it_rested_on_does(string $what, string $because): void
    {
        $this->exemptedReturn(until: $what === 'lapsed' ? '2026-12-10' : null);
        $this->engine()->evaluateEntity($this->entity(), CarbonImmutable::parse('2026-12-05'));
        self::assertSame('exempt', $this->only()->applicability);

        // Somebody picked it up while it was exempt. Their status rested on the exemption too, and
        // the database refuses it beside a duty that applies.
        $this->obligations()->update(['lifecycle_state' => LegalObligation::ASSIGNED]);

        if ($what !== 'lapsed') {
            $this->stopped($this->activity('cosmetics'), '2026-12-10');
        }

        if ($what === 'another') {
            $this->does('warehousing', from: '2026-12-11');
        }

        $summary = $this->scan();
        $after = $this->only();

        self::assertSame(1, $summary['exemptions_ended']);
        self::assertSame(['yes', LegalObligation::PENDING], [$after->applicability, $after->compliance_status]);

        // Kept, with the day it stopped and why, and no longer excusing anything.
        $exception = $after->exceptions()->sole();

        self::assertSame([$this->asOf()->toDateString(), $because], [$exception->ended_on?->toDateString(), $exception->ended_because]);
        self::assertFalse($exception->isStanding());
        self::assertSame('cosmetics', $exception->activity_code);

        // The history says what each answer rested on, and an ended exemption is behind none after it.
        $kept = LegalObligationEvaluation::query()->withoutLegalEntityScope()->orderBy('sequence')->get();
        self::assertCount(1, $kept->firstWhere('applicability', 'exempt')->basis['exemptions']);
        self::assertSame(['yes', []], [$kept->last()->applicability, $kept->last()->basis['exemptions']]);
        self::assertSame(EvaluationReplay::SAME, app(EvaluationReplay::class)->replay($kept->last())['verdict']);

        $again = $this->scan();

        self::assertSame([0, 0], [$again['exemptions_ended'], $again['refreshed']], 'and the next scan writes nothing');
    }

    #[Test]
    public function an_exemption_whose_rule_is_contested_is_neither_ended_nor_confirmed(): void
    {
        $exemption = $this->exemptedReturn();
        $this->scan();

        // What a data repair can leave behind and the registry cannot: a second version of the same
        // dates, neither having replaced the other. Which of them is the law is not settled, and
        // that is no reason to tell somebody the exemption is gone.
        $exemption->replicate()->forceFill(['version_label' => '2026.01-repaired', 'status' => LegalRuleVersion::SUPERSEDED])->save();

        $summary = $this->scan();

        self::assertSame(0, $summary['exemptions_ended']);
        self::assertSame(['two_versions_of_the_rule_claim_the_date'], array_column($summary['declined'], 'reason'));
        self::assertFalse($summary['complete']);
        self::assertSame('exempt', $this->only()->applicability);
        self::assertTrue($this->only()->exceptions()->sole()->isStanding());
    }

    #[Test]
    public function an_exemption_that_holds_again_stands_again(): void
    {
        $this->exemptedReturn();
        $this->scan();

        $was = $this->activity('cosmetics');
        $this->stopped($was, '2026-12-10');
        $this->scan();
        self::assertSame('yes', $this->only()->applicability);

        $this->does('cosmetics', from: '2026-12-15');
        $this->scan();

        self::assertSame('exempt', $this->only()->applicability);
        self::assertTrue($this->only()->exceptions()->sole()->isStanding());
    }

    #[Test]
    public function a_return_that_was_exempt_last_quarter_stays_exempt_for_last_quarter(): void
    {
        $this->exemptedReturn();
        $this->engine()->evaluateEntity($this->entity(), CarbonImmutable::parse('2026-08-15'));

        $this->stopped($this->activity('cosmetics'), '2026-09-30');
        $this->scan();

        self::assertSame(
            ['2026-Q3' => 'exempt', '2026-Q4' => 'yes'],
            $this->obligations()->orderBy('period_key')->pluck('applicability', 'period_key')->all(),
        );
    }

    #[Test]
    public function a_market_brings_the_duties_that_ask_about_selling_there_and_no_others(): void
    {
        $abroad = $this->country('SA', 'Saudi Arabia');

        $this->activeFilingRules([
            $this->filing('foreign_seller', ['all' => [
                ['any_in' => ['input' => 'markets', 'values' => ['SA']]],
                ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]],
            ]]),
            // What that country asks of everybody in it. This business is not in it.
            $this->filing('resident', ['always' => true]),
        ], ['jurisdiction_id' => $abroad->id, 'code' => 'SA.vat']);

        $this->does('cosmetics');
        self::assertSame([], $this->scan()['market_jurisdiction_ids']);
        self::assertSame(0, $this->obligations()->count());

        $this->fact(LegalFactKey::MARKET, ['country' => 'SA'], '2026-03-01', LegalFactKey::VERIFIED);
        $summary = $this->scan();

        self::assertSame([(int) $abroad->id], $summary['market_jurisdiction_ids']);
        self::assertNotContains((int) $abroad->id, $summary['jurisdiction_ids']);
        self::assertTrue($summary['complete']);

        $duty = $this->only();

        self::assertSame(
            [(int) $abroad->id, 'value_added_tax:filing.foreign_seller', 'yes', ['cosmetics']],
            [(int) $duty->jurisdiction_id, $duty->obligation_key, $duty->applicability, $duty->contributions()->pluck('activity_code')->all()],
        );
    }

    #[Test]
    public function a_market_somebody_claimed_makes_the_question_askable_and_not_answered(): void
    {
        $abroad = $this->country('SA', 'Saudi Arabia');
        $this->activeFilingRules(
            [$this->filing('foreign_seller', ['any_in' => ['input' => 'markets', 'values' => ['SA']]])],
            ['jurisdiction_id' => $abroad->id, 'code' => 'SA.vat'],
        );

        $proposed = $this->fact(LegalFactKey::MARKET, ['country' => 'SA'], provenance: LegalFactKey::AI_PROPOSED);
        $this->scan();
        self::assertSame(0, $this->obligations()->count(), 'what a model proposed is not read at all');

        $proposed->forceFill(['provenance' => LegalFactKey::ASSERTED])->save();
        $this->scan();
        self::assertSame('unknown', $this->only()->applicability);
        self::assertSame(LegalObligation::UNKNOWN, $this->only()->compliance_status);
    }

    #[Test]
    public function a_market_that_was_left_brings_nothing_for_a_later_period(): void
    {
        $abroad = $this->country('SA', 'Saudi Arabia');
        $this->activeFilingRules(
            [$this->filing('foreign_seller', ['any_in' => ['input' => 'markets', 'values' => ['SA']]])],
            ['jurisdiction_id' => $abroad->id, 'code' => 'SA.vat'],
        );

        $this->stopped($this->fact(LegalFactKey::MARKET, ['country' => 'SA'], provenance: LegalFactKey::VERIFIED), '2026-09-30');

        $this->engine()->evaluateEntity($this->entity(), CarbonImmutable::parse('2026-08-15'));
        $this->scan();

        self::assertSame(['2026-Q3'], $this->obligations()->pluck('period_key')->all());
    }

    #[Test]
    public function a_region_can_ask_for_what_the_country_above_it_does_not(): void
    {
        $abroad = $this->country('SA', 'Saudi Arabia');
        $region = Jurisdiction::query()->create([
            'code' => 'SA-X1', 'level' => 'region', 'country_code' => 'SA', 'parent_id' => $abroad->id,
            'name' => 'A synthetic region', 'name_ar' => 'منطقة تجريبية',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'created_by' => $this->curator()->id,
        ]);

        $this->activeFilingRules(
            [$this->filing('regional', ['any_in' => ['input' => 'markets', 'values' => ['SA']]])],
            ['jurisdiction_id' => $region->id, 'code' => 'SAX1.vat'],
        );

        $market = $this->fact(LegalFactKey::MARKET, ['country' => 'SA'], provenance: LegalFactKey::VERIFIED);
        self::assertSame([(int) $abroad->id], $this->scan()['market_jurisdiction_ids']);

        $market->forceFill(['value' => ['country' => 'SA', 'jurisdiction_code' => 'SA-X1']])->save();
        self::assertSame([(int) $region->id, (int) $abroad->id], $this->scan()['market_jurisdiction_ids']);
        self::assertSame('yes', $this->only()->applicability);

        // A region of another country is a mistake in the record, and the country is still certain.
        $market->forceFill(['value' => ['country' => 'SA', 'jurisdiction_code' => 'AE-DU']])->save();
        self::assertSame([(int) $abroad->id], $this->scan()['market_jurisdiction_ids']);
    }

    /** @return array<string, mixed> */
    private function scan(): array
    {
        return $this->engine()->evaluateEntity($this->entity(), $this->asOf());
    }

    private function does(string $code, string $from = '2026-01-01'): LegalEntityFact
    {
        return $this->fact(LegalFactKey::ACTUAL_ACTIVITY, ['label' => ucfirst($code), 'code' => $code], $from, LegalFactKey::VERIFIED);
    }

    private function activity(string $code): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()
            ->ofKind(LegalFactKey::ACTUAL_ACTIVITY)->where('value->code', $code)->sole();
    }

    private function stopped(LegalEntityFact $fact, string $lastDay): void
    {
        $fact->forceFill(['effective_to' => $lastDay])->save();
    }

    private function country(string $code, string $name): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => $name, 'name_ar' => $name,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'created_by' => $this->curator()->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $expression
     * @return array<string, mixed>
     */
    private function filing(string $key, array $expression, string $kind = RuleOutcome::FILING_REQUIREMENT): array
    {
        return ['expression' => $expression, 'ruleOverrides' => ['key' => 'filing.'.$key, 'kind' => $kind, 'title' => $key]];
    }
}
