<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Liquidity\AccountTold;
use App\Domain\Intelligence\Liquidity\Ageing;
use App\Domain\Intelligence\Liquidity\CompanyStands;
use App\Domain\Intelligence\Liquidity\ExchangeCost;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Liquidity\Marked;
use App\Domain\Intelligence\Liquidity\MoneyCosts;
use App\Domain\Intelligence\Liquidity\Position;
use App\Domain\Intelligence\Liquidity\Waiting;
use App\Domain\Intelligence\Payables\WorkingCapital;
use App\Domain\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Every figure is worked out by hand beside it. All amounts are invented. */
final class WhatMayBeUsedOfMoneyTest extends TestCase
{
    /** @return iterable<string, array{0: array<string, string|array{0: string, 1: string}>, 1: list<array{0: string, 1: bool}>, 2: string, 3: string, 4: string}> what is told, what is marked, free, missing, state */
    public static function accounts(): iterable
    {
        yield 'booked and available agree' => [['booked' => '1000', 'available' => '1000'], [], '1000', '0', 'ok'];
        yield 'a line of credit counted as available is no money' => [['booked' => '1000', 'available' => '6000', 'credit_line' => '5000'], [], '1000', '0', 'ok'];
        yield 'the hold the bank already took off is not taken off twice: 1000 - 300 = 700' => [['booked' => '1000', 'available' => '700', 'restricted' => '300'], [], '700', '0', 'ok'];
        yield 'a hold the bank tells and leaves among the available is taken off' => [['booked' => '1000', 'available' => '1000', 'restricted' => '300'], [], '700', '0', 'ok'];
        yield 'a person marks what the bank does not know of: 700 - 200 = 500' => [['booked' => '1000', 'available' => '700'], [['200', false]], '500', '0', 'ok'];
        yield 'what a person marked is what the bank left out' => [['booked' => '1000', 'available' => '700', 'restricted' => '300'], [['300', true]], '700', '0', 'ok'];
        yield 'only booked is told: 1000 - 100 - 200 = 700, and it is an estimate' => [['booked' => '1000', 'reserved' => '100'], [['200', false]], '700', '0', 'estimated'];
        yield 'more is held than is there: 100 - 400 = -300' => [['booked' => '100', 'available' => '100'], [['400', false]], '0', '300', 'ok'];
        yield 'below nought at the bank' => [['booked' => '-250', 'available' => '750', 'credit_line' => '1000'], [], '0', '250', 'ok'];
        yield 'nothing there is nought and not unknown' => [['booked' => '0', 'available' => '0'], [], '0', '0', 'ok'];
        yield 'a hold of an earlier day still holds, and is told as taken so' => [['booked' => '1000', 'available' => '1000', 'restricted' => ['300', '2026-05-01']], [], '700', '0', 'estimated'];
        yield 'a newer available with credit in it: 6000 - 5000' => [['booked' => ['1000', '2026-05-30'], 'available' => '6000', 'credit_line' => '5000'], [], '1000', '0', 'estimated'];
        yield 'a newer available is no more than was booked while nobody knows what is in it' => [['booked' => ['1000', '2026-05-30'], 'available' => '6000'], [], '1000', '0', 'estimated'];
        yield 'a newer available that is less is believed' => [['booked' => ['1000', '2026-05-30'], 'available' => '400'], [], '400', '0', 'estimated'];
        yield 'only the available is told, and credit goes off it: 6000 - 5000' => [['available' => '6000', 'credit_line' => '5000'], [], '1000', '0', 'estimated'];
        yield 'an older available beside a newer booked is left aside' => [['booked' => '900', 'available' => ['100', '2026-05-01']], [], '900', '0', 'estimated'];
    }

    /**
     * @param  array<string, string|array{0: string, 1: string}>  $kinds
     * @param  list<array{0: string, 1: bool}>  $marked
     */
    #[Test]
    #[DataProvider('accounts')]
    public function what_may_be_used_is_never_more_than_what_is_there_and_not_held(array $kinds, array $marked, string $free, string $missing, string $state): void
    {
        $position = Liquidity::of($this->account($kinds, $marked));

        self::assertSame([$free, $missing, $state], [self::plain($position->free), self::plain($position->missing), json_decode((string) json_encode($position->free), true)['state']]);
        self::assertSame('2026-05-31', $position->day);
    }

    #[Test]
    public function an_available_smaller_than_the_line_of_credit_is_told_as_what_it_is_or_not_at_all(): void
    {
        $kinds = ['booked' => ['200', '2026-05-30'], 'available' => '300', 'credit_line' => '5000'];
        self::assertFalse(Liquidity::of($this->account($kinds))->free->isAvailable(), 'credit left out, or 4700 of it drawn');
        self::assertFalse(Liquidity::of($this->account(array_diff_key($kinds, ['booked' => 1])))->free->isAvailable());

        $told = $this->account($kinds);
        $before = static fn (string $amount): Position => Liquidity::of(new AccountTold('KWD', $told->kinds, availableBefore: Money::of($amount, 'KWD')));
        // The day before the bank called 200 available of 200 booked: credit is not in that word. Had it said 5200, 4700 would be owed.
        self::assertSame(['300', '0'], [self::plain($before('200')->free), self::plain($before('200')->missing)]);
        self::assertSame(['0', '4700'], [self::plain($before('5200')->free), self::plain($before('5200')->missing)]);
    }

    #[Test]
    public function what_is_pending_and_goes_out_is_taken_off_where_the_balance_does_not_know_of_it(): void
    {
        $waiting = [new Waiting(Money::of('-800', 'KWD'), '2026-05-31'), new Waiting(Money::of('300', 'KWD'), '2026-05-31')];
        $free = fn (array $kinds): Position => Liquidity::of(new AccountTold('KWD', $this->account($kinds)->kinds, waiting: $waiting));

        self::assertSame(['200', '800'], [self::plain($free(['booked' => '1000'])->free), self::plain($free(['booked' => '1000'])->goingOut)]);
        self::assertSame('200', self::plain($free(['booked' => '1000', 'pending' => '-800'])->free), 'told as a balance and as movements it goes off once');
        // What the bank calls available on the same day has it off already, what it called so the day before has not.
        self::assertSame('200', self::plain($free(['booked' => '1000', 'available' => '200'])->free));
        self::assertSame('100', self::plain($free(['booked' => ['900', '2026-05-30'], 'available' => ['900', '2026-05-30']])->free));
    }

    #[Test]
    public function an_account_of_which_nothing_was_told_has_no_nought_anywhere(): void
    {
        $position = Liquidity::of($this->account([]));

        foreach (['booked', 'onItsWay', 'heldBack', 'restricted', 'credit', 'free', 'missing'] as $part) {
            self::assertFalse($position->{$part}->isAvailable(), $part);
        }

        self::assertFalse(Liquidity::total([], 'KWD')->isAvailable());
        self::assertFalse(Liquidity::total([$position->free], 'KWD')->isAvailable());
    }

    #[Test]
    public function what_a_payment_company_holds_is_on_its_way_and_never_free(): void
    {
        $position = Liquidity::of(new AccountTold('KWD', array_map(static fn (string $amount): array => ['amount' => Money::of($amount, 'KWD'), 'day' => '2026-05-31'], ['available' => '200', 'pending' => '94', 'reserved' => '30']), isWithAPayer: true));

        self::assertSame(['294', '30', false, false], [self::plain($position->onItsWay), self::plain($position->heldBack), $position->free->isAvailable(), $position->booked->isAvailable()]);
    }

    #[Test]
    public function the_sum_of_two_companies_hides_that_one_of_them_is_short(): void
    {
        $ok = static fn (string $amount): Metric => Metric::ok(Money::of($amount, 'KWD'));
        // 1000 + 50 is more than 100 + 500, and still the second is 450 short.
        $both = Liquidity::together([new CompanyStands(1, $ok('1000'), $ok('100')), new CompanyStands(2, $ok('50'), $ok('500'))], 'KWD');

        self::assertSame(['1050', [2], '450', true], [self::plain($both->free), array_keys($both->short), self::plain(Metric::ok($both->short[2])), $both->isHidden]);

        // Where one is not known the sum says so, and nobody is told short for want of knowing.
        $one = Liquidity::together([new CompanyStands(1, $ok('1000'), $ok('100')), new CompanyStands(2, Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT), $ok('500'))], 'KWD');
        self::assertTrue($one->free->isEstimated());
        self::assertSame([[], false], [$one->short, $one->isHidden]);
    }

    #[Test]
    public function what_moved_between_two_own_accounts_is_neither_in_nor_out(): void
    {
        $flow = Liquidity::withoutOwn(Metric::ok(Money::of('900', 'KWD')), Metric::ok(Money::of('700', 'KWD')), [Money::of('400', 'KWD'), Money::of('50', 'USD')]);

        self::assertSame(['500', '300'], [self::plain($flow['in']), self::plain($flow['out'])]);
    }

    #[Test]
    public function what_is_late_is_sorted_by_how_late_and_what_has_no_day_stands_apart(): void
    {
        $open = static fn (string $amount, ?string $due, string $in = 'KWD'): array => ['amount' => Money::of($amount, $in), 'due' => $due];
        $found = Ageing::of([$open('10', '2026-05-31'), $open('20', '2026-05-30'), $open('5', '2026-05-24'), $open('40', '2026-05-23'), $open('7', '2026-04-01'), $open('3', null), $open('9', '2026-06-04', 'USD')], '2026-05-31');

        self::assertSame(['not_due' => ['10', 1], 'week' => ['25', 2], 'month' => ['40', 1], 'longer' => ['7', 1], 'no_day' => ['3', 1]], array_map(static fn (array $one): array => [self::plain($one['amount']), $one['count']], $found['KWD']));
        self::assertSame(['not_due'], array_keys($found['USD']));
    }

    #[Test]
    public function a_fee_told_by_the_payment_and_by_the_payout_is_counted_once(): void
    {
        $ok = static fn (string $amount): Metric => Metric::ok(Money::of($amount, 'KWD'));
        $none = Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);
        $told = ['payments' => $ok('6'), 'payouts' => $ok('6'), 'disputes' => $ok('5'), 'bank' => $ok('2'), 'exchange' => $ok('1')];

        // 6 + 5 + 2 + 1
        self::assertSame('14', self::plain(MoneyCosts::of($told, 'KWD')['total']));
        // Where the payments say nothing the payout speaks: 7 + 5 + 2 + 1.
        $costs = MoneyCosts::of(['payments' => $none, 'payouts' => $ok('7')] + $told, 'KWD');
        self::assertSame(['15', false, true], [self::plain($costs['total']), $costs['parts']['payments']['is_counted'], $costs['parts']['payouts']['is_counted']]);
        self::assertFalse($costs['total']->isEstimated());
        self::assertTrue(MoneyCosts::of(['bank' => $none] + $told, 'KWD')['total']->isEstimated());
        self::assertFalse(MoneyCosts::of(array_map(static fn (): Metric => $none, $told), 'KWD')['total']->isAvailable());
    }

    #[Test]
    public function the_rate_of_the_bank_against_that_of_the_day_is_a_cost_either_way(): void
    {
        // 1000 dollars at 0.31 are 310. The bank made 306.90 of them: 3.10, one in a hundred.
        $in = ExchangeCost::of(Metric::ok(Money::of('310', 'KWD')), Money::of('306.90', 'KWD'), true);
        self::assertSame(['3.1', '1'], [self::plain($in['cost']), self::plain($in['percent'])]);
        // For the same thousand it took 313.10 where it paid them.
        $out = ExchangeCost::of(Metric::ok(Money::of('-310', 'KWD')), Money::of('-313.10', 'KWD'), false);
        self::assertSame(['3.1', '1'], [self::plain($out['cost']), self::plain($out['percent'])]);
        self::assertFalse(ExchangeCost::of(Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE), Money::of('1', 'KWD'), true)['cost']->isAvailable());
    }

    #[Test]
    public function the_days_money_is_tied_up_need_every_part_of_them(): void
    {
        $ok = static fn (string $amount): Metric => Metric::ok(Money::of($amount, 'KWD'));
        $open = ['receivables' => $ok('300'), 'payables' => $ok('120'), 'stock' => $ok('240')];
        // Customers 300 / 900 x 90 = 30, goods 240 / 360 x 90 = 60, suppliers 120 / 360 x 90 = 30, so 60 in all and 420 tied up.
        $found = WorkingCapital::of($open, ['sales' => $ok('900'), 'cost' => $ok('360')], 90);
        self::assertSame(['30', '60', '30', '60', '420'], array_map(static fn (string $one): string => self::plain($found[$one]), ['customer_days', 'stock_days', 'supplier_days', 'cycle', 'tied']));

        $found = WorkingCapital::of(['stock' => Metric::unavailable(Unavailable::VALUATION_NOT_AVAILABLE)] + $open, ['sales' => $ok('900'), 'cost' => $ok('360')], 90);
        self::assertSame(['30', false, false, false], [self::plain($found['customer_days']), $found['stock_days']->isAvailable(), $found['cycle']->isAvailable(), $found['tied']->isAvailable()]);
        self::assertFalse(WorkingCapital::of($open, ['sales' => $ok('0'), 'cost' => $ok('360')], 90)['customer_days']->isAvailable());
    }

    /**
     * @param  array<string, string|array{0: string, 1: string}>  $kinds
     * @param  list<array{0: string, 1: bool}>  $marked
     */
    private function account(array $kinds, array $marked = []): AccountTold
    {
        return new AccountTold('KWD', array_map(static fn (string|array $one): array => ['amount' => Money::of(is_array($one) ? $one[0] : $one, 'KWD'), 'day' => is_array($one) ? $one[1] : '2026-05-31'], $kinds),
            array_map(static fn (array $one): Marked => new Marked(Money::of($one[0], 'KWD'), $one[1]), $marked));
    }

    private static function plain(Metric $figure): string
    {
        $said = (string) $figure->decimal();

        return str_contains($said, '.') ? rtrim(rtrim($said, '0'), '.') : $said;
    }
}
