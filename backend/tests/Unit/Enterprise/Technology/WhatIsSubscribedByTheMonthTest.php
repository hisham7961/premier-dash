<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Technology;

use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Intelligence\Technology\Moved;
use App\Domain\Intelligence\Technology\Recurring;
use App\Domain\Intelligence\Technology\Subscribed;
use App\Domain\Intelligence\Technology\Terms;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** What is subscribed by the month and how it moved, each figure worked out by hand. */
final class WhatIsSubscribedByTheMonthTest extends TestCase
{
    #[Test]
    public function each_part_is_told_apart_and_they_lead_from_the_first_amount_to_the_last(): void
    {
        $moved = $this->ofMay([
            $this->one('stays', ['2026-01-10' => ['active', '10']]),
            // 120 a year is 10 a month; in May it is raised to 180, which is 15.
            $this->one('more', ['2026-01-10' => ['active', '120', 'year'], '2026-05-10' => ['active', '180', 'year']]),
            $this->one('less', ['2026-01-10' => ['active', '30'], '2026-05-10' => ['active', '20']]),
            $this->one('lost', ['2026-01-10' => ['active', '7'], '2026-05-20' => ['ended', '7']]),
            $this->one('paused', ['2026-01-10' => ['active', '8'], '2026-05-20' => ['paused', '8']]),
            $this->one('resumed', ['2026-01-10' => ['active', '6'], '2026-03-01' => ['paused', '6'], '2026-05-02' => ['active', '6']]),
            $this->one('new', ['2026-05-12' => ['active', '9']]),
            // Paid from January to February under another subscription.
            $this->one('first', ['2026-01-10' => ['active', '5'], '2026-02-10' => ['ended', '5']], 'comes-back'),
            $this->one('second', ['2026-05-15' => ['active', '4']], 'comes-back'),
            $this->one('tries', ['2026-05-25' => ['trial', '100']]),
        ]);

        // 10 + 10 + 30 + 7 + 8 = 65, and 10 + 15 + 20 + 6 + 9 + 4 = 64.
        self::assertSame(['65', '64'], [self::say($moved->opening), self::say($moved->closing)]);
        self::assertSame(['new' => '9', 'more' => '5', 'back' => '10', 'moved_in' => '0', 'less' => '10', 'paused' => '8', 'lost' => '7', 'moved_out' => '0', 'unclear' => '0'], array_map(self::say(...), $moved->amounts));
        self::assertSame(['opening' => 5, 'closing' => 6, 'lost' => 1, 'paused' => 1], $moved->people);
        self::assertSame(1, $moved->counts['trials']);
        // One of five left: 20 %. 65 less 25 is 40 of 65; with the 5 more it is 45 of 65.
        self::assertSame(['20', '61.538462', '69.230769'], [self::say($moved->churn()), self::say($moved->keptOfRevenue()), self::say($moved->keptWithMore())]);
    }

    #[Test]
    public function a_day_and_a_week_are_worth_what_they_are_in_the_subscriptions_of_the_books(): void
    {
        $month = static fn (string $every, int $count = 1): ?BigDecimal => (new Terms(self::day('2026-01-10'), 'active', '7', 'USD', $every, $count))->monthly(self::day('2026-05-01'));

        // An average month has 30.436875 days: 7 a day is 213.058125, and 7 a week as much as the month has days.
        self::assertSame(['213.058125', '30.436875', '7', '3.5'], [self::say($month('day')), self::say($month('week')), self::say($month('month')), self::say($month('month', 2))]);

        foreach ([['day', 3], ['week', 2], ['month', 3], ['year', 1]] as [$every, $count]) {
            self::assertTrue(BillingPeriod::of($every, $count)->monthlyFrom('7')->isEqualTo($month($every, $count)->toScale(6, RoundingMode::HalfUp)), $every);
        }
    }

    #[Test]
    public function a_failed_card_and_an_end_that_is_announced_are_not_the_end(): void
    {
        $moved = $this->ofMay([
            $this->one('card', ['2026-01-10' => ['active', '10'], '2026-05-10' => ['overdue', '10']]),
            $this->one('leaving', ['2026-01-10' => ['active', '12'], '2026-05-11' => ['ending', '12']]),
        ]);

        self::assertSame(['22', '22', '0'], [self::say($moved->opening), self::say($moved->closing), self::say($moved->amounts['lost'])]);
        self::assertSame(0, $moved->people['lost']);
    }

    #[Test]
    public function a_reduction_counts_until_the_day_it_ends_and_its_end_is_more_without_anybody_new(): void
    {
        // 29 less 9 until the middle of May, and nothing new was ever told.
        $coupon = new Subscribed('s', 'c', self::day('2026-01-10'), [new Terms(self::day('2026-01-10'), 'active', '29', 'USD', 'month', reduction: '9', reductionEnds: self::day('2026-05-15'))]);
        $moved = $this->ofMay([$coupon]);

        self::assertSame(['20', '29', '9', '0'], [self::say($moved->opening), self::say($moved->closing), self::say($moved->amounts['more']), self::say($moved->amounts['new'])]);
    }

    #[Test]
    public function who_holds_two_and_ends_one_pays_less_and_is_still_there(): void
    {
        $moved = $this->ofMay([
            $this->one('a', ['2026-01-10' => ['active', '10']], 'same'),
            $this->one('b', ['2026-01-10' => ['active', '5'], '2026-05-10' => ['ended', '5']], 'same'),
        ]);

        self::assertSame(['opening' => 1, 'closing' => 1, 'lost' => 0, 'paused' => 0], $moved->people);
        self::assertSame(['2', '1', '5'], [(string) $moved->counts['opening'], (string) $moved->counts['closing'], self::say($moved->amounts['lost'])]);
    }

    #[Test]
    public function one_that_goes_from_one_project_to_another_is_neither_lost_nor_new_in_either(): void
    {
        $moves = new Subscribed('s', 'c', self::day('2026-01-10'), [
            new Terms(self::day('2026-01-10'), 'active', '10', 'USD', 'month', project: 1), new Terms(self::day('2026-05-10'), 'active', '14', 'USD', 'month', project: 2),
        ]);
        [$from, $to, $whole] = [$this->ofMay([$moves], 1), $this->ofMay([$moves], 2), $this->ofMay([$moves])];

        self::assertSame(['10', '0', '10', '0'], [self::say($from->opening), self::say($from->closing), self::say($from->amounts['moved_out']), self::say($from->amounts['lost'])]);
        self::assertSame(['0', '14', '14', '0'], [self::say($to->opening), self::say($to->closing), self::say($to->amounts['moved_in']), self::say($to->amounts['new'])]);
        self::assertSame(['10', '14', '4'], [self::say($whole->opening), self::say($whole->closing), self::say($whole->amounts['more'])]);
        self::assertNull($to->churn(), 'There was nobody in it at the beginning, so there is no share of them.');
    }

    #[Test]
    public function what_was_read_first_long_after_it_began_is_known_by_its_dates_and_said_to_be_inferred(): void
    {
        // Read on 20 May for the first time: it began in January, was tried for two weeks and ended on 12 May.
        $ended = new Subscribed('s', 'c', self::day('2026-01-10'), [new Terms(self::day('2026-05-20'), 'ended', '10', 'USD', 'month', endedAt: self::day('2026-05-12'))], self::day('2026-01-24'));
        $moved = $this->ofMay([$ended]);

        self::assertSame(['10', '0', '10'], [self::say($moved->opening), self::say($moved->closing), self::say($moved->amounts['lost'])]);
        self::assertSame(1, $moved->unknown['inferred']);
        self::assertSame('2026-01-24', $ended->paidSince()?->toDateString());
        self::assertSame('trial', $ended->at(self::day('2026-01-20'))?->state);
        self::assertSame('ended', $ended->at(self::day('2026-05-13'))?->state, 'An end told late counts from the day it happened.');
    }

    #[Test]
    public function what_has_no_price_or_no_rate_is_counted_beside_the_amounts_and_never_as_nought(): void
    {
        $moved = $this->ofMay([$this->one('a', ['2026-01-10' => ['active', '10']]), $this->one('b', ['2026-01-10' => ['active', null]]), $this->one('c', ['2026-01-10' => ['active', '10', 'month', 'SEK']])]);

        self::assertSame(['10', '10'], [self::say($moved->opening), self::say($moved->closing)]);
        self::assertSame([1, 1, 3], [$moved->unknown['unpriced'], $moved->unknown['unturned'], $moved->people['closing']]);
    }

    #[Test]
    public function those_who_began_together_are_followed_month_by_month(): void
    {
        $months = [self::day('2026-01-01'), self::day('2026-02-01'), self::day('2026-03-01'), self::day('2026-04-01')];
        $rows = Recurring::together([
            $this->one('a', ['2026-01-10' => ['active', '10']]),
            $this->one('b', ['2026-01-12' => ['active', '10'], '2026-02-12' => ['ended', '10']]),
            // Tried in January and paid from February on: it belongs to February.
            $this->one('c', ['2026-01-20' => ['trial', '20'], '2026-02-03' => ['active', '20'], '2026-03-05' => ['active', '30']]),
            $this->one('d', ['2026-01-20' => ['trial', '20'], '2026-02-03' => ['ended', '20']]),
        ], $months, ['USD' => '1']);

        self::assertSame([[2, [2, 1, 1]], [1, [1, 1]], [0, [0]]], array_map(static fn (array $one): array => [$one['people'], $one['stay']], $rows));
        self::assertSame([['20', '20', '10', '10'], ['20', '20', '30'], ['0', '0']], array_map(static fn (array $one): array => array_map(self::say(...), [$one['amount'], ...$one['worth']]), $rows));
    }

    /** @param  list<Subscribed>  $all */
    private function ofMay(array $all, ?int $project = null): Moved
    {
        $moved = Recurring::between($all, self::day('2026-05-01'), self::day('2026-06-01'), ['USD' => '1', 'SEK' => null], $project);
        $end = array_reduce(Moved::UP, static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($moved->amounts[$one]), $moved->opening);
        $end = array_reduce(Moved::DOWN, static fn (BigDecimal $sum, string $one): BigDecimal => $sum->minus($moved->amounts[$one]), $end);
        self::assertTrue($end->isEqualTo($moved->closing), "The parts lead to {$end} and not to {$moved->closing}.");

        return $moved;
    }

    /** @param  array<string, array{0: string, 1: ?string, 2?: string, 3?: string}>  $states  by the day they began: state, price, every, currency */
    private function one(string $key, array $states, ?string $customer = null): Subscribed
    {
        $told = [];

        foreach ($states as $day => $of) {
            $told[] = new Terms(self::day($day), $of[0], $of[1], $of[3] ?? 'USD', $of[2] ?? 'month', endedAt: $of[0] === 'ended' ? self::day($day) : null);
        }

        return new Subscribed($key, $customer ?? 'of '.$key, self::day((string) array_key_first($states)), $told);
    }

    private static function day(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, 'UTC');
    }

    private static function say(?BigDecimal $amount): string
    {
        return $amount === null ? '-' : (string) $amount->strippedOfTrailingZeros();
    }
}
