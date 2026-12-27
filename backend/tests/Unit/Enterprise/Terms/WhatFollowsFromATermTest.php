<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Terms;

use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Intelligence\Agreements\Charge;
use App\Domain\Intelligence\Agreements\Credited;
use App\Domain\Intelligence\Agreements\Lateness;
use App\Domain\Intelligence\Agreements\Period;
use App\Domain\Intelligence\Agreements\Reckon;
use App\Domain\Intelligence\Agreements\Reckoned;
use App\Domain\Intelligence\Agreements\Step;
use App\Domain\Intelligence\Agreements\Tariff;
use App\Domain\Intelligence\Agreements\Traded;
use App\Domain\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every figure here was worked out by hand first; how, stands beside it. All of it is invented. */
final class WhatFollowsFromATermTest extends TestCase
{
    /** @return iterable<string, array{list<Step>, string, string, string}> steps, on what, bought, what follows */
    public static function byHand(): iterable
    {
        $five = [new Step('100000', '5')];
        $two = [new Step('200000', '7'), new Step('100000', '5')];

        yield 'one unit below the step nothing follows' => [$five, Bargain::WHOLE, '99999.99', '0.00'];
        yield 'at the step it holds for the whole: 100,000 x 5 %' => [$five, Bargain::WHOLE, '100000', '5000.00'];
        yield 'at the step nothing is above it' => [$five, Bargain::ABOVE, '100000', '0.00'];
        yield 'more than the step was asked and the step itself is not enough' => [[new Step('100000', '5', isOver: true)], Bargain::WHOLE, '100000', '0.00'];
        yield 'on the whole: 120,000 x 5 %' => [$five, Bargain::WHOLE, '120000', '6000.00'];
        yield 'on what is above: 20,000 x 5 %' => [$five, Bargain::ABOVE, '120000', '1000.00'];
        yield 'the higher step holds for the whole: 250,000 x 7 %' => [$two, Bargain::WHOLE, '250000', '17500.00'];
        yield 'each slice by its own step: 100,000 x 5 % + 50,000 x 7 %' => [$two, Bargain::ABOVE, '250000', '8500.00'];
        yield 'one sum on reaching it' => [[new Step('50000', sum: '750')], Bargain::WHOLE, '61000', '750.00'];
        yield 'half a cent goes up, once: 100,010.10 x 5 % = 5,000.505' => [$five, Bargain::WHOLE, '100010.10', '5000.51'];
    }

    /** @param  list<Step>  $steps */
    #[DataProvider('byHand')]
    public function test_what_follows_is_what_was_worked_out_by_hand(array $steps, string $on, string $bought, string $follows): void
    {
        $told = self::reckoned(new Bargain($steps, Bargain::AMOUNT, $on, 'year', 'USD', Bargain::NET, '2026-01-01', '2026-12-31'), [self::line('A', '2026-02-10', $bought)]);

        $this->assertSame($follows, (string) $told->periods[0]->earned?->amount);
    }

    public function test_what_went_back_comes_off_and_what_does_not_count_is_named_with_its_reason(): void
    {
        $its = new Bargain([new Step('100000', '5')], Bargain::AMOUNT, Bargain::WHOLE, 'year', 'USD', Bargain::NET, '2026-01-01', '2026-12-31', lessReturns: true, notArticles: ['sample'], countries: ['KW']);
        // 60,000 + 50,000 - 8,000 = 102,000, and 5 % of it 5,100. All others would bring it to 5,100 and more.
        $lines = [
            self::line('A', '2026-02-10', '60000'), self::line('B', '2026-05-04', '50000'), self::line('R', '2026-07-01', '8000', isBack: true),
            self::line('C', '2026-06-01', '20000', currency: 'EUR'), self::line('D', '2026-06-02', '15000', article: 'sample'), self::line('E', '2026-06-03', '9000', state: Traded::CANCELLED),
            self::line('F', '2026-06-04', '7000', country: 'AE'), self::line('G', '2026-06-05', null), self::line('H', '2026-06-06', '3000', state: Traded::WAITS), self::line('I', '2025-12-31', '40000'), self::line('J', '2026-08-01', '5100', creditOf: 7),
        ];
        $told = self::reckoned($its, $lines, [new Credited(1, '2027-01-10', '2026-12-31', '3000', 'USD'), new Credited(2, '2026-01-10', '2025-12-31', '900', 'USD'), new Credited(3, '2027-01-10', '2026-12-31', '50', 'EUR')]);
        $year = $told->periods[0];

        $this->assertSame(['102000', '5100.00', '3000.00', '2100.00', null], [(string) $year->amount, (string) $year->earned?->amount, (string) $year->credited?->rounded()->amount, (string) $year->open?->rounded()->amount, $year->beyond?->amount->__toString()]);
        $this->assertSame([['A', '60000'], ['B', '50000'], ['R', '-8000']], array_map(static fn (array $one): array => [$one['line']->number, $one['amount']], $year->rests));
        $this->assertSame(['C' => 'another_currency', 'D' => 'another_article', 'E' => 'cancelled', 'F' => 'another_country', 'G' => 'amount_unknown', 'H' => 'not_yet', 'J' => 'is_a_credit'], self::why($year->out));
        $this->assertSame(['I' => 'outside_its_days'], self::why($told->outside));
        $this->assertSame([Period::SOME_UNKNOWN], $year->because);
        $this->assertCount(count($lines), [...$year->rests, ...$year->out, ...$told->outside], 'Each line does one thing once.');
    }

    public function test_an_agreement_that_changes_in_the_middle_of_the_year_speaks_with_two_voices(): void
    {
        $lines = [self::line('A', '2026-03-01', '110000'), self::line('B', '2026-07-10', '40000'), self::line('C', '2026-09-01', '90000')];
        // The first until June: 110,000 x 5 %. The second from August on: 90,000 of 150,000. July belongs to neither.
        $first = self::reckoned(new Bargain([new Step('100000', '5')], Bargain::AMOUNT, Bargain::WHOLE, 'year', 'USD', Bargain::NET, '2026-01-01', '2026-06-30'), $lines);
        $second = self::reckoned(new Bargain([new Step('150000', '7')], Bargain::AMOUNT, Bargain::WHOLE, 'year', 'USD', Bargain::NET, '2026-08-01'), $lines);

        $this->assertSame(['5500.00', [Period::CUT]], [(string) $first->periods[0]->earned?->amount, $first->periods[0]->because]);
        $this->assertSame(['0.00', '60000', '10500'], [(string) $second->periods[0]->earned?->amount, (string) $second->periods[0]->reached?->missing, rtrim(rtrim((string) $second->periods[0]->reached?->thenEarned, '0'), '.')]);
        $this->assertSame(['B' => 'outside_its_days', 'C' => 'outside_its_days'], self::why($first->outside));
        $this->assertSame(['A' => 'outside_its_days', 'B' => 'outside_its_days'], self::why($second->outside));
    }

    public function test_a_year_is_counted_from_its_first_day_also_where_one_month_was_asked(): void
    {
        $its = new Bargain([new Step('100000', '5')], Bargain::AMOUNT, Bargain::WHOLE, 'year', 'USD', Bargain::NET, '2025-04-15', yearOfAgreement: true);
        $told = Reckon::of($its, [self::line('A', '2026-04-14', '100000'), self::line('B', '2026-04-15', '30000')], [], '2026-05-01', '2026-05-31', '2026-05-31');

        $this->assertSame([['2026-04-15', '2027-04-14', false]], array_map(static fn (Period $one): array => [$one->stretch->from, $one->stretch->to, $one->stretch->isCut], $told->periods));
        $this->assertSame(['70000', [Period::STILL_RUNS]], [(string) $told->periods[0]->reached?->missing, $told->periods[0]->because]);
    }

    public function test_by_order_each_order_has_to_reach_the_step_alone(): void
    {
        // 1,200 x 2 % = 24 and 600 + 500 = 1,100 x 2 % = 22; 900 is below 1,000.
        $told = self::reckoned(new Bargain([new Step('1000', '2')], Bargain::AMOUNT, Bargain::WHOLE, 'order', 'KWD', Bargain::NET, '2026-01-01'), [
            self::line('A', '2026-02-10', '1200', currency: 'KWD'), self::line('B', '2026-02-11', '900', currency: 'KWD'), self::line('C', '2026-02-12', '600', currency: 'KWD'), self::line('C', '2026-02-12', '500', currency: 'KWD'),
        ]);

        $this->assertSame('46.000', (string) $told->periods[0]->earned?->amount);
        $this->assertNull($told->periods[0]->reached, 'Of many orders none is on its way to a next step.');
    }

    public function test_pieces_and_a_least_quantity(): void
    {
        // 500 pieces, 20 of them back: 480 x 0.250 = 120; to the least of 600 are missing 120.
        $told = self::reckoned(new Bargain([new Step('400', each: '0.250')], Bargain::PIECES, Bargain::WHOLE, 'year', 'KWD', Bargain::NET, '2026-01-01', least: '600'), [
            self::line('A', '2026-02-10', null, pieces: '500', currency: 'KWD'), self::line('B', '2026-02-11', null, pieces: '20', isBack: true, currency: 'KWD'),
        ]);

        $this->assertSame(['120.000', '120', [Period::RETURNS_NOT_SAID]], [(string) $told->periods[0]->earned?->amount, (string) $told->periods[0]->short, $told->periods[0]->because]);
    }

    public function test_more_credited_than_worked_out_is_no_debt_and_is_told(): void
    {
        $told = self::reckoned(new Bargain([new Step('1000', '5')], Bargain::AMOUNT, Bargain::WHOLE, 'year', 'USD', Bargain::NET, '2026-01-01', '2026-12-31'), [self::line('A', '2026-02-10', '2000')], [new Credited(1, '2027-01-10', '2026-06-01', '130', 'USD')]);

        $this->assertSame(['100.00', '0.00', '30.00'], [(string) $told->periods[0]->earned?->amount, (string) $told->periods[0]->open?->rounded()->amount, (string) $told->periods[0]->beyond?->rounded()->amount]);
    }

    public function test_what_has_no_one_result_is_refused_and_not_guessed(): void
    {
        $this->assertSame('percent_above_pieces', Bargain::cannotBeWorkedOut([new Step('10', '5')], Bargain::PIECES, Bargain::ABOVE, 'year', 'USD'));
        $this->assertSame('two_steps_alike', Bargain::cannotBeWorkedOut([new Step('10', '5'), new Step('10.00', '7')], Bargain::AMOUNT, Bargain::WHOLE, 'year', 'USD'));
        $this->expectException(InvalidArgumentException::class);
        new Bargain([new Step('10', '5')], Bargain::AMOUNT, Bargain::WHOLE, 'year', null, Bargain::NET, '2026-01-01');
    }

    public function test_a_commission_beside_what_was_taken(): void
    {
        // 15 % + 0.500: of 100 is 15.500, of 40 is 6.500. Taken 18.000 and 6.500: 2.500 too much, at one order.
        $told = (new Tariff('15', '0.5', 'KWD'))->against([new Charge('1', 'S1', '2026-05-01', '100', '18', 'KWD'), new Charge('2', 'S2', '2026-05-02', '40', '6.501', 'KWD'), new Charge('3', 'S3', '2026-05-02', '40', null, 'KWD'), new Charge('4', 'S4', '2026-05-02', '40', '6', 'USD')]);

        $this->assertSame(['22.000', '24.501', '2.501', 2], [(string) $told->agreed->rounded()->amount, (string) $told->taken->rounded()->amount, (string) $told->more()?->rounded()->amount, $told->number]);
        $this->assertSame([['S1', '2.500']], array_map(static fn (array $one): array => [$one['charge']->number, (string) $one['more']->rounded()->amount], $told->apart));
        $this->assertSame(['fee_unknown', 'another_currency'], array_column($told->out, 'why'));
        $this->assertSame(['1.000', '3.000'], [(string) (new Tariff('2', null, 'KWD', '1', '3'))->on('10')->amount, (string) (new Tariff('2', null, 'KWD', '1', '3'))->on('1000')->amount]);
    }

    public function test_days_agreed_and_what_is_credited_for_too_many(): void
    {
        $this->assertSame('2026-05-31', Lateness::lastDay('2026-05-01', 30));
        // From Thursday 7 May five days of work, without Friday and Saturday: 10, 11, 12, 13, 14.
        $this->assertSame('2026-05-14', Lateness::lastDay('2026-05-07', 5, true));
        $this->assertSame([0, 9, null, 1], [Lateness::days('2026-05-14', '2026-05-14', '2026-06-30'), Lateness::days('2026-05-14', '2026-05-23', '2026-06-30'), Lateness::days('2026-05-14', null, '2026-05-14'), Lateness::days('2026-05-14', null, '2026-05-15')]);
        // Nine days late, 2 % a week of 1,000: one whole week, two that have begun, and never above 3 %.
        $of = Money::of('1000', 'USD');
        $this->assertSame(['20.00', '40.00', '30.00', '20.00'], [
            (string) Lateness::credit($of, '2', 'week', 9, false, null)->amount, (string) Lateness::credit($of, '2', 'week', 9, true, null)->amount, (string) Lateness::credit($of, '2', 'week', 9, true, '3')->amount, (string) Lateness::credit($of, '2', 'once', 9, false, null)->amount,
        ]);
    }

    /** @param  list<Traded>  $lines  @param  list<Credited>  $credits */
    private static function reckoned(Bargain $its, array $lines, array $credits = []): Reckoned
    {
        return Reckon::of($its, $lines, $credits, '2026-01-01', '2026-12-31', '2027-02-01');
    }

    private static function line(string $number, string $on, ?string $net, string $article = 'lamp', ?string $pieces = null, string $currency = 'USD', bool $isBack = false, string $state = Traded::STANDS, ?string $country = 'KW', ?int $creditOf = null): Traded
    {
        return new Traded($number, $number, $on, $article, 'Invented', $pieces, $net, null, $currency, $isBack, $state, $country, creditOf: $creditOf);
    }

    /** @param  list<array{line: Traded, why: string}>  $out  @return array<string, string> */
    private static function why(array $out): array
    {
        return array_combine(array_map(static fn (array $one): string => $one['line']->number, $out), array_column($out, 'why'));
    }
}
