<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\MoneyAnomalies\BalanceStep;
use App\Domain\Intelligence\MoneyAnomalies\FeeRate;
use App\Domain\Intelligence\MoneyAnomalies\MoneyAnomalies;
use App\Domain\Intelligence\MoneyAnomalies\Moved;
use App\Domain\Intelligence\MoneyAnomalies\Question;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What is asked about, and what is not. All of it is invented. */
final class WhatStandsOutAtTheBankTest extends TestCase
{
    #[Test]
    public function the_same_amount_to_the_same_side_on_one_day_is_asked_about_once(): void
    {
        $found = $this->asked([$this->moved(1, '-40', side: 'a'), $this->moved(2, '-40', side: 'a'), $this->moved(3, '-40', side: 'b'), $this->moved(4, '-40', side: null), $this->moved(5, '-40', side: null), $this->moved(6, '-40', '2026-05-21', side: 'a')]);

        self::assertSame(['twice:1'], $found);
    }

    #[Test]
    public function a_movement_nobody_explains_is_asked_about_only_after_a_week(): void
    {
        self::assertSame(['unexplained:1'], $this->asked([$this->moved(1, '90', '2026-05-24', isExplained: false), $this->moved(2, '90', '2026-05-25', isExplained: false)]));
    }

    #[Test]
    public function a_balance_the_movements_do_not_come_to_names_what_is_missing(): void
    {
        $money = static fn (string $amount): Money => Money::of($amount, 'KWD');
        // 100 + 40 is 140 and the next statement begins with 125: 15 went somewhere.
        $found = MoneyAnomalies::in([], [new BalanceStep(7, '2026-05-10', '2026-05-12', $money('100'), $money('125'), $money('40')), new BalanceStep(7, '2026-05-12', '2026-05-14', $money('125'), $money('130'), $money('5'))], [], '2026-05-01', '2026-05-31');

        self::assertCount(1, $found);
        // The same out of the closing balances and the movements, whatever order they are told in: 40 before the twelfth, 5 after it.
        $closing = static fn (string $day, string $amount): array => ['source' => 7, 'day' => $day, 'amount' => $money($amount)];
        $steps = MoneyAnomalies::steps([$closing('2026-05-14', '130'), $closing('2026-05-10', '100'), $closing('2026-05-12', '125')], [$this->moved(3, '5', '2026-05-13'), $this->moved(1, '9', '2026-05-10'), $this->moved(2, '40', '2026-05-12')]);
        self::assertSame(['40', '5'], array_map(static fn (BalanceStep $one): string => (string) $one->moved->amount->strippedOfTrailingZeros(), $steps));
        self::assertSame(['gap', '-15.000', '2026-05-12'], [$found[0]->kind, Money::of($found[0]->amount->decimal(), 'KWD')->rounded()->toDecimalString(), $found[0]->day]);
    }

    #[Test]
    public function a_fee_is_new_only_on_an_account_that_was_read_before_and_higher_only_beside_enough_of_them(): void
    {
        $before = $this->usual();
        self::assertSame(['fee_new:90'], $this->asked([...$before, $this->moved(90, '-5', kind: 'fee')]));
        self::assertSame([], $this->asked([$before[0], $this->moved(90, '-5', kind: 'fee')]), 'read for the first time');

        $fees = array_map(fn (int $at): Moved => $this->moved(60 + $at, '-3', '2026-04-0'.($at + 1), kind: 'fee'), range(0, 4));
        self::assertSame(['fee_higher:91'], $this->asked([...$before, ...$fees, $this->moved(90, '-3', kind: 'fee'), $this->moved(91, '-4', kind: 'fee')]));
        self::assertSame([], $this->asked([...$before, $fees[0], $this->moved(91, '-4', kind: 'fee')]), 'one fee says nothing of what is usual');
    }

    #[Test]
    public function a_rate_that_rose_by_a_tenth_is_asked_about_where_there_are_enough_payments(): void
    {
        $rate = static fn (string $now, string $before, int $n): FeeRate => new FeeRate(7, '2026-05-31', Metric::ok(BigDecimal::of($now)), Metric::ok(BigDecimal::of($before)), $n, $n);
        $kinds = static fn (FeeRate $one): array => array_map(static fn (Question $found): string => $found->kind, MoneyAnomalies::in([], [], [$one], '2026-05-01', '2026-05-31'));

        self::assertSame(['rate_higher'], $kinds($rate('2.60', '2.00', 30)));
        self::assertSame([], $kinds($rate('2.60', '2.00', 29)));
        self::assertSame([], $kinds($rate('2.05', '2.00', 300)));
        self::assertSame([], $kinds($rate('1.50', '2.00', 300)));
    }

    #[Test]
    public function an_amount_far_from_the_usual_needs_a_usual(): void
    {
        self::assertSame(['unusual:90'], $this->asked([...$this->usual(), $this->moved(90, '900'), $this->moved(91, '120')]));
        self::assertSame([], $this->asked([...array_slice($this->usual(), 0, 19), $this->moved(90, '900')]));
    }

    /** @return list<Moved> twenty of 90 to 109 in the weeks before */
    private function usual(): array
    {
        return array_map(fn (int $at): Moved => $this->moved($at + 1, (string) (90 + $at), CarbonImmutable::parse('2026-04-01')->addDays($at)->toDateString()), range(0, 19));
    }

    private function moved(int $id, string $amount, string $day = '2026-05-20', ?string $side = null, string $kind = 'transfer', bool $isExplained = true): Moved
    {
        return new Moved($id, 7, $day, Money::of($amount, 'KWD'), $side, $kind, $isExplained);
    }

    /**
     * @param  list<Moved>  $movements
     * @return list<string>
     */
    private function asked(array $movements): array
    {
        return array_map(static fn (Question $one): string => $one->key, MoneyAnomalies::in($movements, [], [], '2026-05-01', '2026-05-31'));
    }
}
