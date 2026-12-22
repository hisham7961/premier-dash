<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\ScenarioHeadline;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Domain\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an answer says first: the figure its author asked for, or the sentence that stands in for it.
 *
 * A wrong headline is worse than none, because it is the only line many readers take in. Each case
 * is one way the answer below it can come out.
 */
final class ScenarioHeadlineTest extends TestCase
{
    /** @return iterable<string, array{0: list<array<string, mixed>>, 1: string, 2: string, 3: int}> */
    public static function limits(): iterable
    {
        $limit = static fn (array $how): array => [
            'kind' => RuleOutcome::REGISTRATION_THRESHOLD, 'rule_version_id' => 7, 'limit' => '150000', 'limit_currency' => 'AED',
            'supposed_figure' => '400000', 'supposed_currency' => 'AED', 'crossed' => true, 'covers' => 'yes', 'applies' => 'yes', 'headroom' => null, ...$how,
        ];
        $missing = ['kind' => RuleOutcome::REGISTRATION_THRESHOLD, 'rule_version_id' => null, 'crossed' => null, 'covers' => 'unknown'];

        yield 'passed, and the month is known' => [[$limit(['crossing' => ['month' => '2027-04']])], 'This passes the registration limit in April 2027', 'يتجاوز هذا حدّ التسجيل في أبريل 2027', 0];
        yield 'passed, with no month' => [[$limit(['crossing' => ['month' => null]])], 'This passes the registration limit', 'يتجاوز هذا حدّ التسجيل', 0];
        yield 'passed, and nobody knows whether it binds this business' => [[$limit(['covers' => 'unknown', 'applies' => 'unknown'])], 'This passes the registration limit', 'يتجاوز هذا حدّ التسجيل', 1];
        yield 'above a limit that is somebody else\'s' => [[$limit(['covers' => 'no', 'applies' => 'no'])], 'The registration limit on file does not apply to this', 'حدّ التسجيل المسجَّل لا ينطبق على هذا', 0];
        yield 'below it' => [[$limit(['crossed' => false, 'applies' => 'no'])], 'This stays below the registration limit', 'يبقى هذا دون حدّ التسجيل', 0];
        yield 'one of two passed' => [[$limit([]), $limit(['crossed' => false])], 'This passes 1 of 2 registration limits', 'يتجاوز هذا 1 من أصل 2 من حدود التسجيل', 0];

        // Two silences, and neither may read as staying below a limit.
        yield 'a figure nobody has' => [[$limit(['crossed' => null, 'supposed_figure' => null])], 'Whether this passes a registration limit is not known', 'لا يُعرف هل يتجاوز هذا حدّ التسجيل', 0];
        yield 'a limit nobody has' => [[$missing], 'No approved rule states a registration limit here', 'لا قاعدة معتمدة تنصّ هنا على حدّ تسجيل', 0];
    }

    /** @param  list<array<string, mixed>>  $entries */
    #[Test]
    #[DataProvider('limits')]
    public function a_turnover_is_set_against_the_limit_and_never_reassures_without_one(array $entries, string $en, string $ar, int $caveats): void
    {
        $said = ScenarioHeadline::of(['scenario_type' => LegalScenarioType::THRESHOLD_CROSSING, 'legal_impact' => $entries]);

        self::assertSame([$en, $ar], [$said['statement'], $said['statement_ar']]);
        self::assertCount($caveats, $said['also']);
        self::assertNull($said['figure']);
    }

    #[Test]
    public function the_room_above_or_below_a_limit_is_named_and_never_signed(): void
    {
        $against = static fn (string $supposed, string $room): array => ScenarioHeadline::of([
            'scenario_type' => LegalScenarioType::THRESHOLD_CROSSING,
            'legal_impact' => [[
                'kind' => RuleOutcome::REGISTRATION_THRESHOLD, 'rule_version_id' => 7, 'limit' => '150000', 'limit_currency' => 'AED',
                'supposed_figure' => $supposed, 'supposed_currency' => 'AED', 'crossed' => str_starts_with($room, '-'), 'covers' => 'yes', 'applies' => 'yes',
                'headroom' => SimulatedBasis::estimated(Money::of($room, 'AED')),
            ]],
        ])['beside'];

        $over = $against('400000', '-250000');
        self::assertSame(['The limit', 'Sales supposed', 'Above it by'], array_column($over, 'label'));
        self::assertSame('250000.00', $over[2]['figure']->jsonSerialize()['value']);

        // The limit is stated by a rule. What is set against it is not.
        self::assertSame(['ok', 'estimated', 'estimated'], array_map(static fn (array $one): string => $one['figure']->jsonSerialize()['state'], $over));

        self::assertSame('Room left below it', $against('100000', '50000')[2]['label']);
    }

    /** @return iterable<string, array{0: list<string>, 1: string, 2: string, 3: list<string>}> */
    public static function destinations(): iterable
    {
        yield 'one, needed' => [['yes'], 'Registration would be needed there', 'يلزم التسجيل هناك', []];
        yield 'one, not known' => [['unknown'], 'Whether registration is needed there is not known', 'لا يُعرف هل يلزم التسجيل هناك', []];
        yield 'some, and the rest not known' => [['yes', 'no', 'unknown', 'yes'], 'Registration would be needed in 2 of 4 places', 'يلزم التسجيل في 2 من 4 أماكن', ['For 1 of them it is not known.']];
        yield 'none needed' => [['no', 'no'], 'Registration would not be needed in any of them', 'لا يلزم التسجيل في أيٍّ منها', []];
        yield 'nothing settled' => [['unknown', 'unknown'], 'Whether registration is needed is not settled for any of them', 'لم يُبَتّ في لزوم التسجيل في أيٍّ منها', []];
        yield 'no, and one not known' => [['no', 'unknown'], 'Registration would not be needed in 1 of 2 places', 'لا يلزم التسجيل في 1 من مكانين', ['For 1 of them it is not known.']];
    }

    /**
     * @param  list<string>  $answers
     * @param  list<string>  $also
     */
    #[Test]
    #[DataProvider('destinations')]
    public function a_place_nobody_has_rules_for_is_never_counted_as_one_that_asks_for_nothing(array $answers, string $en, string $ar, array $also): void
    {
        $said = ScenarioHeadline::of([
            'scenario_type' => LegalScenarioType::NEW_MARKET,
            'destinations' => array_map(static fn (string $answer): array => ['registration' => $answer], $answers),
        ]);

        self::assertSame([$en, $ar], [$said['statement'], $said['statement_ar']]);
        self::assertSame($also, array_column($said['also'], 'en'));
    }

    /** @return iterable<string, array{0: string, 1: array{0: int, 1: int, 2: int}, 2: string, 3: list<string>}> */
    public static function effects(): iterable
    {
        yield 'a branch and a company differ' => [LegalScenarioType::NEW_BRANCH, [2, 1, 4], '3 duties are not the same for both', ['On a branch only: 2.', 'On a separate company only: 1.', '4 duties are not settled yet.']];
        yield 'they do not' => [LegalScenarioType::NEW_BRANCH, [0, 0, 0], 'The same duties either way', []];
        yield 'nobody knows' => [LegalScenarioType::NEW_BRANCH, [0, 0, 1], 'No difference between them is settled yet', ['1 duty is not settled yet.']];

        yield 'duties begin and end' => [LegalScenarioType::STRUCTURE_CHANGE, [1, 2, 0], '2 duties would begin', ['1 duty would end.']];
        yield 'one ends' => [LegalScenarioType::STRUCTURE_CHANGE, [1, 0, 0], '1 duty would end', []];
        yield 'nothing changes' => [LegalScenarioType::STRUCTURE_CHANGE, [0, 0, 0], 'No duty on file would begin or end', []];
        yield 'nothing is settled' => [LegalScenarioType::STRUCTURE_CHANGE, [0, 0, 3], 'What would change is not settled yet', ['3 duties are not settled yet.']];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $counts  the first side only, the second only, not settled
     * @param  list<string>  $also
     */
    #[Test]
    #[DataProvider('effects')]
    public function two_situations_are_compared_by_what_differs(string $type, array $counts, string $en, array $also): void
    {
        $said = ScenarioHeadline::of(['scenario_type' => $type, 'comparisons' => [[
            'effects' => [['effect' => 'only_first', 'count' => $counts[0]], ['effect' => 'only_second', 'count' => $counts[1]], ['effect' => 'both', 'count' => 9], ['effect' => 'not_settled', 'count' => $counts[2]]],
        ]]]);

        self::assertSame($en, $said['statement']);
        self::assertSame($also, array_column($said['also'], 'en'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['statement_ar']);
    }

    #[Test]
    public function a_move_whose_other_side_is_out_of_reach_does_not_say_that_nothing_changes(): void
    {
        $said = ScenarioHeadline::of(['scenario_type' => LegalScenarioType::RELOCATION, 'comparisons' => [], 'legs' => [
            ['reachable' => true, 'note' => null, 'note_ar' => null],
            ['reachable' => false, 'note' => 'This company is not among the ones you are viewing.', 'note_ar' => 'هذه الشركة ليست ضمن ما تعرضه الآن.'],
        ]]);

        self::assertSame('What would change is not settled yet', $said['statement']);
        self::assertSame(['This company is not among the ones you are viewing.'], array_column($said['also'], 'en'));
    }

    #[Test]
    public function what_is_left_after_tax_gives_way_to_the_profit_before_it_when_no_rule_taxes_it(): void
    {
        $change = SimulatedBasis::estimated(Money::of('900', 'KWD'));
        $financial = ['impact' => ['net_profit' => ['change' => $change], 'revenue' => ['change' => $change]]];
        $unknown = Metric::unavailable(Unavailable::NO_LEGAL_COVERAGE, 'No approved rule taxes a profit here.');

        $taxed = ScenarioHeadline::of(['scenario_type' => LegalScenarioType::SALES_GROWTH, 'financial' => $financial, 'tax' => [
            'liability' => $change, 'change' => $change, 'net_profit_after_tax' => ['change' => SimulatedBasis::estimated(Money::of('819', 'KWD'))],
        ]]);
        self::assertSame('Change in what is left after tax', $taxed['label']);
        self::assertSame('819.000', $taxed['figure']->jsonSerialize()['value']);

        $untaxed = ScenarioHeadline::of(['scenario_type' => LegalScenarioType::SALES_GROWTH, 'financial' => $financial, 'tax' => [
            'liability' => $unknown, 'change' => $unknown, 'net_profit_after_tax' => ['change' => $unknown],
        ]]);
        self::assertSame('Change in profit, before tax', $untaxed['label']);
        self::assertSame('900.000', $untaxed['figure']->jsonSerialize()['value']);

        // And a reader who may see neither is told that, in the place the figure would have been.
        $withheld = ScenarioHeadline::of(['scenario_type' => LegalScenarioType::SALES_GROWTH, 'tax' => ['liability' => $unknown], 'financial' => [
            'revenue' => Metric::unavailable(Unavailable::NOT_PERMITTED, 'Your role does not show you these figures.'),
        ]]);
        self::assertSame('not_permitted', $withheld['figure']->jsonSerialize()['reason']);
        self::assertSame([], $withheld['beside']);
    }

    #[Test]
    public function a_place_with_no_rules_is_not_a_place_that_asks_for_nothing(): void
    {
        $asked = static fn (array $counts): string => (string) ScenarioHeadline::of(['scenario_type' => LegalScenarioType::NEW_ENTITY, 'counts' => $counts])['statement'];

        self::assertSame('6 duties would apply', $asked([['would_apply' => 4, 'not_settled' => 0], ['would_apply' => 2, 'not_settled' => 1]]));
        self::assertSame('Nothing is settled yet', $asked([['would_apply' => 0, 'not_settled' => 2]]));
        self::assertSame('No approved rule says anything about this', $asked([]));
    }

    #[Test]
    public function arabic_counts_the_way_arabic_counts(): void
    {
        $asked = static fn (int $count): string => (string) ScenarioHeadline::of([
            'scenario_type' => LegalScenarioType::NEW_ENTITY, 'counts' => [['would_apply' => $count, 'not_settled' => 0]],
        ])['statement_ar'];

        self::assertSame(
            ['ينطبق واجب واحد', 'ينطبق واجبان', 'تنطبق 7 واجبات', 'ينطبق 14 واجباً', 'ينطبق 100 واجب'],
            array_map($asked, [1, 2, 7, 14, 100]),
        );
    }
}
