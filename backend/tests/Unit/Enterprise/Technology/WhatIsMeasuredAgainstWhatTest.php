<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Technology\BillAgainstLedger;
use App\Domain\Intelligence\Technology\Idle;
use App\Domain\Intelligence\Technology\IdleResources;
use App\Domain\Intelligence\Technology\ModelledMonth;
use App\Domain\Intelligence\Technology\PlannedItem;
use App\Domain\Intelligence\Technology\ProjectProgress;
use App\Domain\Intelligence\Technology\Rented;
use App\Domain\Intelligence\Technology\ServiceLevel;
use App\Domain\Intelligence\Technology\Spans;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The engines of technology against tables worked out by hand. */
final class WhatIsMeasuredAgainstWhatTest extends TestCase
{
    #[Test]
    public function a_thousand_at_29_with_8_each_and_4000_anyway_leave_17000_and_191_carry_it(): void
    {
        $month = ModelledMonth::of(Metric::ok(1000), self::usd('29'), self::usd('8'), self::usd('4000'));

        self::assertSame(['29000', '12000', '17000', '21', '191'], array_map(self::say(...), [$month->brings, $month->costs, $month->leaves, $month->leftOfOne, $month->breakEven]));
        // 190 bring 3,990 and do not carry 4,000; at 4,200 it is 200 exactly and not 201.
        self::assertSame('200', self::say(ModelledMonth::of(Metric::ok(10), self::usd('29'), self::usd('8'), self::usd('4200'))->breakEven));
    }

    #[Test]
    public function what_is_not_known_of_a_month_leaves_no_result_and_a_credit_larger_than_its_bill_needs_nobody(): void
    {
        $unknown = ModelledMonth::of(Metric::ok(1000), self::usd('29'), Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT), self::usd('4000'));
        self::assertSame(['29000', '-', '-', '-'], array_map(self::say(...), [$unknown->brings, $unknown->costs, $unknown->leaves, $unknown->breakEven]));

        $credit = ModelledMonth::of(Metric::ok(10), self::usd('29'), self::usd('8'), self::usd('-50'));
        self::assertSame(['30', '260', '0'], array_map(self::say(...), [$credit->costs, $credit->leaves, $credit->breakEven]));

        $loses = ModelledMonth::of(Metric::ok(10), self::usd('8'), self::usd('9'), self::usd('100'));
        self::assertSame(['-110', '-'], [self::say($loses->leaves), self::say($loses->breakEven)]);
    }

    #[Test]
    public function what_one_subscriber_leaves_is_told_over_a_horizon_with_a_name(): void
    {
        // 10 a month and one of ten leaves each month: 10 + 9 + 8.1 = 27.1 over three.
        self::assertSame('27.1', self::say(ModelledMonth::over(self::usd('10'), Metric::ok(10), 3)));
        self::assertSame('120', self::say(ModelledMonth::over(self::usd('10'), Metric::ok(0), 12)));
    }

    /** @return iterable<string, array{0: list<int|string|null>, 1: string, 2: ?string, 3: string}> */
    public static function days(): iterable
    {
        $day = 86_400;
        yield 'no time at all that counts yet' => [[0, 0, 0, '99.9'], ServiceLevel::NOT_KNOWN, null, '0'];
        yield 'watched the whole day, 60 seconds down, 99.9 promised: 86 are allowed' => [[$day, $day, 60, '99.9'], ServiceLevel::KEPT, '99.930555', '100'];
        yield 'the same with 90 seconds down' => [[$day, $day, 90, '99.9'], ServiceLevel::BROKEN, '99.895833', '100'];
        yield 'watched for 20 % of the day and always up: the rest could be anything' => [[$day, 17_280, 0, '99.9'], ServiceLevel::NOT_KNOWN, '100', '20'];
        yield 'watched for 20 % of the day and down for longer than the whole day allows' => [[$day, 17_280, 100, '99.9'], ServiceLevel::BROKEN, '99.421296', '20'];
        yield 'not watched at all is not down' => [[$day, 0, 0, '99.9'], ServiceLevel::NOT_KNOWN, null, '0'];
        yield 'nothing was promised' => [[$day, $day, 9_000, null], ServiceLevel::NOT_PROMISED, '89.583333', '100'];
        yield 'an hour of announced maintenance is left out: 82 are allowed, and of 3,660 down 60 count' => [[$day, $day, 3_660, '99.9', 3_600, 3_600], ServiceLevel::KEPT, '95.763888', '100'];
    }

    /** @param  list<int|string|null>  $told */
    #[Test]
    #[DataProvider('days')]
    public function a_promise_is_kept_or_broken_only_where_the_unseen_time_could_not_change_it(array $told, string $state, ?string $seen, string $watched): void
    {
        $level = ServiceLevel::of(...$told);

        self::assertSame([$state, $seen, $watched], [$level->state, $level->seen === null ? null : (string) $level->seen->strippedOfTrailingZeros(), (string) $level->watched->strippedOfTrailingZeros()]);
    }

    #[Test]
    public function progress_is_told_against_a_plan_only_and_a_range_where_nothing_is_told_of_an_item(): void
    {
        $item = static fn (string $code, string $needs, array $steps, int $weight = 1, array $inferred = []): PlannedItem => new PlannedItem($code, $code, $weight, $needs, $steps + array_fill_keys(PlannedItem::STEPS, null), $inferred);
        [$merged, $open, $unknown] = [$item('a', 'merged', ['committed' => true, 'merged' => true]), $item('b', 'merged', ['committed' => true, 'merged' => false]), $item('c', 'tested', ['committed' => true, 'merged' => true], 2)];

        self::assertSame(Unavailable::NO_TARGET_SET, ProjectProgress::of(null)->share->reason);
        self::assertSame('50', self::say(ProjectProgress::of([$merged, $open])->share));
        // Weights 1, 1 and 2: one of four is done, and the two of the unknown item may be.
        $range = ProjectProgress::of([$merged, $open, $unknown]);
        self::assertSame(['25.000000', '75.000000', 1, 1, 1], [$range->share->lowDecimal(), $range->share->highDecimal(), $range->done, $range->open, $range->notTold]);
        self::assertSame(['yes' => 2, 'no' => 1, 'not_told' => 0], $range->steps['merged']);
        // Merged and never tested: a later step does not stand for the one before.
        self::assertFalse($item('d', 'tested', ['merged' => true, 'tested' => false, 'released' => true])->isDone());
        self::assertTrue(ProjectProgress::of([$item('e', 'released', ['released' => true], inferred: ['released'])])->share->isEstimated());
    }

    #[Test]
    public function a_bill_and_the_own_ledger_are_two_words_for_one_sum(): void
    {
        $of = static fn (?string $ledger, ?string $bill, bool $isOpen = false): array => [($it = BillAgainstLedger::of($ledger === null ? null : Money::of($ledger, 'USD'), false, $bill === null ? null : Money::of($bill, 'USD'), $isOpen))->state, self::say($it->difference)];

        self::assertSame([BillAgainstLedger::AGREES, '0.5'], $of('99.5', '100'));
        self::assertSame([BillAgainstLedger::BILL_IS_MORE, '20'], $of('80', '100'));
        self::assertSame([BillAgainstLedger::BILL_IS_LESS, '-20'], $of('120', '100'));
        self::assertSame([BillAgainstLedger::STILL_OPEN, '~20'], $of('80', '100', true));
        self::assertSame([[BillAgainstLedger::NO_BILL, '-'], [BillAgainstLedger::NOT_IN_THE_LEDGER, '-']], [$of('80', null), $of(null, '100')]);
    }

    #[Test]
    public function what_nobody_watched_is_not_idle(): void
    {
        $server = static fn (string $key, array $busy, string $price = '96'): Rented => new Rented($key, 'server', $key.'.invalid', 'on', Money::of($price, 'USD'), busy: $busy);
        $told = IdleResources::among([
            $server('quiet', array_fill(0, 14, '1')), $server('one-busy-day', [...array_fill(0, 13, '1'), '60']), $server('a-week', array_fill(0, 7, '1')), $server('unwatched', []),
            new Rented('seats', 'seat_plan', 'Invented tool', 'on', Money::of('300', 'USD'), 25, 9), new Rented('full', 'seat_plan', 'Other tool', 'on', Money::of('300', 'USD'), 5, 5),
            new Rented('off', 'server', 'off.invalid', 'off', Money::of('10', 'USD')), new Rented('d1', 'domain', 'same.example', 'on'), new Rented('d2', 'domain', 'Same.example', 'on'),
        ]);

        // 16 of 25 seats of 300 is 192.
        self::assertSame([['seats', Idle::EMPTY_SEATS, '192'], ['quiet', Idle::BARELY_USED, '96'], ['off', Idle::OFF_AND_PAID, '10'], ['d2', Idle::TWICE, '-']], array_map(static fn (Idle $one): array => [$one->what->key, $one->why, self::say($one->aMonth)], $told['idle']));
        self::assertSame(['a-week', 'unwatched'], array_column($told['not_watched'], 'key'));
    }

    #[Test]
    public function what_leaves_between_two_shares_leaves_one_worth_between_two_amounts(): void
    {
        // None of ten leaves: 30 over three months. One of ten each month: 27.1.
        $worth = ModelledMonth::over(self::usd('10'), Metric::range(0, 10, 'One nobody tells of.'), 3);

        self::assertTrue($worth->isRange());
        self::assertSame(['27.1', '30'], [(string) BigDecimal::of((string) $worth->lowDecimal())->strippedOfTrailingZeros(), (string) BigDecimal::of((string) $worth->highDecimal())->strippedOfTrailingZeros()]);
    }

    #[Test]
    public function a_bill_read_in_part_is_neither_more_nor_less_than_the_ledger(): void
    {
        $told = BillAgainstLedger::of(Money::of('6', 'USD'), false, Money::of('2', 'USD'), false, false);

        self::assertSame([BillAgainstLedger::NOT_READ_WHOLE, 'estimated'], [$told->state, $told->bill->state]);
    }

    /** 100 for doing nothing and 40 for its name are 100 of one server; the other server is 60. */
    #[Test]
    public function what_could_be_saved_counts_one_thing_once_and_by_its_larger_amount(): void
    {
        $idle = static fn (string $why, string $key, string $amount, string $currency = 'USD'): Idle => new Idle($why, new Rented($key, 'server', $key, 'on'), Metric::ok(Money::of($amount, $currency)), []);

        self::assertSame('160', self::say(Metric::ok(IdleResources::together([$idle('a', 's1', '40'), $idle('b', 's1', '100'), $idle('a', 's2', '60'), $idle('a', 's3', '7', 'KWD')], 'USD'))));
        self::assertNull(IdleResources::together([], 'USD'));
    }

    #[Test]
    public function an_hour_that_lies_in_two_stretches_is_one_hour(): void
    {
        $at = static fn (string $time): CarbonImmutable => CarbonImmutable::parse("2026-05-04T{$time}:00Z");
        [$from, $to] = [$at('00:00'), $at('12:00')];
        $out = Spans::joined([[$at('08:00'), $at('09:00')], [$at('07:00'), $at('08:30')], [$at('11:00'), $at('13:00')], [$at('07:15'), $at('07:20')], [$at('14:00'), $at('15:00')]], $from, $to);

        self::assertSame(3 * 3600, Spans::seconds($out));
        self::assertSame(3600 + 1800, Spans::shared($out, Spans::joined([[$at('06:00'), $at('08:00')], [$at('11:30'), $at('12:00')]], $from, $to)));
        self::assertSame([], Spans::joined([[$at('13:00'), $at('14:00')]], $from, $to));
    }

    private static function usd(string $amount): Metric
    {
        return Metric::ok(Money::of($amount, 'USD'));
    }

    private static function say(Metric $figure): string
    {
        if (! $figure->isAvailable()) {
            return '-';
        }

        $digits = $figure->money()?->toDecimalString() ?? (string) $figure->decimal();

        return ($figure->isEstimated() ? '~' : '').(str_contains($digits, '.') ? rtrim(rtrim($digits, '0'), '.') : $digits);
    }
}
