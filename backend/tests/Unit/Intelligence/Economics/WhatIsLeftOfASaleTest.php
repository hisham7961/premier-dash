<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Economics\Allocation;
use App\Domain\Intelligence\Economics\Attribution;
use App\Domain\Intelligence\Economics\BankRecord;
use App\Domain\Intelligence\Economics\BroughtIn;
use App\Domain\Intelligence\Economics\Claim;
use App\Domain\Intelligence\Economics\Contribution;
use App\Domain\Intelligence\Economics\Goods;
use App\Domain\Intelligence\Economics\Landed;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Intelligence\Economics\Settled;
use App\Domain\Intelligence\Economics\Settlement;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The examples of V7 with their numbers worked out by hand beside them. */
final class WhatIsLeftOfASaleTest extends TestCase
{
    /** 300 − 80 − 20 − 6 − 45 = 149, which is 49.666…% of 300. */
    #[Test]
    public function what_is_left_of_a_sale_is_an_estimate_where_the_share_of_advertising_is_one(): void
    {
        $costs = [
            Part::known('goods', 'Goods', 'البضاعة', self::kwd('80')), Part::known('delivery', 'Delivery', 'التوصيل', self::kwd('20')), Part::known('fee', 'Payment fee', 'رسوم الدفع', self::kwd('6')),
        ];

        $left = Contribution::of(Metric::ok(self::kwd('300')), [...$costs, Part::known('ads', 'Advertising', 'الإعلان', self::kwd('45'))]);
        $this->assertSame('149.000', $left->amount->money()?->toResponseString());
        $this->assertSame('49.666666666667', $left->share->decimal());
        $this->assertFalse($left->amount->isEstimated());

        $guessed = Contribution::of(Metric::ok(self::kwd('300')), [...$costs, Part::assumed('ads', 'Advertising', 'الإعلان', self::kwd('45'), 'nothing shows that it was this advertisement')]);
        $this->assertSame('149.000', $guessed->amount->money()?->toResponseString());
        $this->assertTrue($guessed->amount->isEstimated());
        $this->assertTrue($guessed->share->isEstimated());
        $this->assertSame('يستند إلى الإعلان، وهو موزّع أو مفترض.', $guessed->amount->basisIn('ar'));
    }

    #[Test]
    public function a_cost_nobody_told_is_named_and_never_nought(): void
    {
        $left = Contribution::of(Metric::ok(self::kwd('300')), [Part::missing('goods', 'Goods', 'البضاعة'), Part::known('fee', 'Payment fee', 'رسوم الدفع', self::kwd('6')), Part::missing('delivery', 'Delivery', 'التوصيل')]);

        $this->assertSame('294.000', $left->amount->money()?->toResponseString());
        $this->assertSame('Before goods and delivery, which nobody told.', $left->amount->basisIn('en'));
        $this->assertFalse($left->isWhole());
        $this->assertNull($left->told()['parts'][0]['amount']);

        $none = Contribution::of(Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT), [Part::known('fee', 'Payment fee', 'رسوم الدفع', self::kwd('6'))]);
        $this->assertFalse($none->amount->isAvailable());
        $this->assertFalse(Contribution::of(Metric::ok(self::kwd('0')), [])->share->isAvailable());
    }

    /** 300 taken, 6 kept: 294 is to be expected, and stays unverified until something ties a movement at the bank to it. */
    #[Test]
    public function what_should_come_is_not_what_came_until_the_bank_shows_it_and_something_ties_the_two(): void
    {
        $fee = [Part::known('fee', 'Payment fee', 'رسوم الدفع', self::kwd('6'))];
        $of = static fn (BankRecord ...$bank): Settled => Settlement::of(Metric::ok(self::kwd('300')), $fee, self::kwd('294'), array_values($bank));

        $this->assertSame('294.000', $of()->expected->money()?->toResponseString());
        $this->assertSame(Settled::UNVERIFIED, $of()->state);
        $this->assertFalse($of()->arrived->isAvailable());
        $this->assertSame(Settled::UNVERIFIED, $of(new BankRecord(self::kwd('294'), '2026-05-14', null))->state);
        $this->assertSame(Settled::VERIFIED, $of(new BankRecord(self::kwd('294'), '2026-05-14', 'reference po-1'))->state);

        $short = $of(new BankRecord(self::kwd('200'), '2026-05-14', 'reference po-1'), new BankRecord(self::kwd('90.500'), '2026-05-15', 'reference po-1'));
        $this->assertSame([Settled::SHORT, '-3.500'], [$short->state, $short->difference->money()?->toResponseString()]);

        $elsewhere = $of(new BankRecord(Money::of('960', 'USD'), '2026-05-14', 'reference po-1'));
        $this->assertSame([Settled::NOT_COMPARABLE, false], [$elsewhere->state, $elsewhere->difference->isAvailable()]);
    }

    /** §6.1: 50,000 at a return of 4 sells 200,000, of which 45% is 90,000 and after advertising 40,000. It pays for itself at 1 / 0.45. */
    #[Test]
    public function a_return_says_nothing_before_the_margin_is_beside_it(): void
    {
        [$spend, $return, $margin] = [Metric::ok(self::kwd('50000')), Metric::ok(BigDecimal::of('4')), Metric::ok(BigDecimal::of('45'))];
        $sales = UnitEconomics::salesAt($spend, $return);

        $this->assertSame('200000.000', $sales->money()?->toResponseString());
        $this->assertSame('40000.000', UnitEconomics::afterAdvertising($sales, $margin, $spend)->money()?->toResponseString());
        $this->assertStringStartsWith('2.2222222', (string) UnitEconomics::breakEvenReturn($margin)->decimal());
        $this->assertSame('135.000', UnitEconomics::mostForAnOrder(Metric::ok(self::kwd('300')), $margin)->money()?->toResponseString());
        $this->assertFalse(UnitEconomics::breakEvenReturn(Metric::ok(BigDecimal::zero()))->isAvailable());
        $this->assertFalse(UnitEconomics::perOne($spend, Metric::ok(0))->isAvailable());
        $this->assertFalse(UnitEconomics::afterAdvertising($sales, Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT), $spend)->isAvailable());
        $this->assertTrue(UnitEconomics::afterAdvertising($sales, $margin->doubted('A guess of ours.', 'تقدير منا.'), $spend)->isEstimated());
        $this->assertStringStartsWith('2.5', (string) UnitEconomics::monthsToPayBack(Metric::ok(self::kwd('25')), Metric::ok(self::kwd('10')))->decimal());
    }

    /** A reduction of 10 over lines of 1, 1 and 1 is 3.334, 3.333 and 3.333, which is 10 again. */
    #[Test]
    public function a_reduction_on_a_whole_order_is_divided_over_its_lines_to_the_last_digit(): void
    {
        $shares = Allocation::of(self::kwd('10'), ['a' => '1', 'b' => '1', 'c' => '1'], 'value of the line');
        $this->assertSame(['a' => '3.334', 'b' => '3.333', 'c' => '3.333'], array_map(static fn (Money $one): string => $one->toResponseString(), $shares->each));
        $this->assertTrue($shares->unallocated->isZero());

        // Yen has no smaller coin: 100 over 1, 1 and 4 is 16.67, 16.67 and 66.67, so one of them bears one more.
        $yen = array_map(static fn (Money $one): string => $one->toResponseString(), Allocation::of(Money::of('100', 'JPY'), ['1', '1', '4'], 'value of the line')->each);
        $this->assertSame(['17', '17', '66'], $yen);
        $back = array_map(static fn (Money $one): string => $one->toResponseString(), Allocation::of(self::kwd('-10'), ['a' => '1', 'b' => '2'], 'value of the line')->each);
        $this->assertSame(['a' => '-3.333', 'b' => '-6.667'], $back);
    }

    #[Test]
    public function what_nobody_approved_a_driver_for_stays_unallocated(): void
    {
        foreach ([[['a' => '1', 'b' => '2'], null], [['a' => '1', 'b' => null], 'hours'], [['a' => '0', 'b' => '0'], 'hours'], [[], 'hours']] as [$weights, $driver]) {
            $shares = Allocation::of(self::kwd('90'), $weights, $driver);
            $this->assertSame([[], '90.000'], [$shares->each, $shares->unallocated->toResponseString()]);
            $this->assertNotNull($shares->whyAr);
        }

        $this->assertTrue(Allocation::of(self::kwd('90'), ['a' => '1', 'b' => '2'], 'hours, version 3')->of('b')?->isEstimated());
    }

    /**
     * Platforms A and B claim 300 and 200 of 400 sold. Not told which orders, 300 to 400 of it was theirs, and 100 to 200
     * is claimed twice. Told that B names an order A names too, it is 300 and the overlap 200.
     */
    #[Test]
    public function two_claims_to_one_order_are_not_two_sales(): void
    {
        $sales = Metric::ok(self::kwd('400'));
        $unnamed = Attribution::of([new Claim('A', self::kwd('300')), new Claim('B', self::kwd('200'))], $sales);
        $this->assertFalse($unnamed->isOverlapKnown);
        $this->assertSame(['500.000', '300.000000', '400.000000', '100.000000', '200.000000'], [$unnamed->claimed->money()?->toResponseString(), ...array_map(self::six(...), [$unnamed->sold->lowDecimal(), $unnamed->sold->highDecimal(), $unnamed->overlap->lowDecimal(), $unnamed->overlap->highDecimal()])]);

        $named = Attribution::of([new Claim('A', self::kwd('200'), order: '1'), new Claim('A', self::kwd('100'), order: '2'), new Claim('B', self::kwd('200'), order: '1')], $sales);
        $this->assertTrue($named->isOverlapKnown);
        $this->assertSame(['300.000', '200.000', '100.000'], array_map(static fn (Metric $one): ?string => $one->money()?->toResponseString(), [$named->sold, $named->overlap, $named->unclaimed]));
        $this->assertTrue($named->sold->isEstimated());
    }

    /** Goods of 100 (1 kg, 10 pieces) and 300 (3 kg, 10 pieces). Freight 40 by weight is 10 and 30, duty 20 by value is 5 and 15: 115 and 345. */
    #[Test]
    public function goods_cost_what_was_paid_for_them_and_their_share_of_the_way(): void
    {
        $goods = [new Goods('a', '10', self::kwd('100'), '1'), new Goods('b', '10', self::kwd('300'), '3')];
        $freight = new BroughtIn('freight', 'Freight', 'الشحن', self::kwd('40'), BroughtIn::BY_WEIGHT);
        $duty = new BroughtIn('duty', 'Duty', 'الجمارك', self::kwd('20'), BroughtIn::BY_VALUE);
        $told = static fn (array $lines, string $what): array => array_map(static fn (array $one): ?string => $one[$what]->money()?->toResponseString(), $lines);

        $landed = Landed::of($goods, [$freight, $duty]);
        $this->assertSame(['a' => '115.000', 'b' => '345.000'], $told($landed['lines'], 'landed'));
        $this->assertSame(['a' => '11.500', 'b' => '34.500'], $told($landed['lines'], 'each'));

        $some = Landed::of($goods, [$freight, new BroughtIn('duty', 'Duty', 'الجمارك', null, BroughtIn::BY_VALUE), new BroughtIn('room', 'Volume', 'الحجم', self::kwd('9'), BroughtIn::BY_VOLUME)]);
        $this->assertSame(['a' => '110.000', 'b' => '330.000'], $told($some['lines'], 'landed'));
        $this->assertStringStartsWith('Before duty and volume, which nobody told.', (string) $some['lines']['a']['landed']->basisIn('en'));
        $this->assertSame(['room'], array_map(static fn (array $one): string => $one['cost']->key, $some['unallocated']));
    }

    /** 300 taken, and nobody told the fee. The bank is held against the 294 the payer says it paid, and without them against nothing. */
    #[Test]
    public function what_reached_the_bank_is_neither_short_nor_right_while_a_fee_is_not_known(): void
    {
        $of = static fn (string $came, ?string $told): Settled => Settlement::of(Metric::ok(self::kwd('300')), [Part::missing('fee', 'Fee', 'رسوم')], $told === null ? null : self::kwd($told), [new BankRecord(self::kwd($came), '2026-05-14', 'reference po-1')]);
        $said = static fn (Settled $one): array => [$one->state, $one->against, $one->difference->money()?->toResponseString(), $one->difference->isEstimated()];

        $this->assertSame([Settled::VERIFIED, 'told', '0.000', false], $said($of('294', '294')));
        $this->assertSame([Settled::OVER, 'told', '6.000', false], $said($of('300', '294')));
        $this->assertSame([Settled::NOT_ENOUGH_TOLD, null, '-6.000', true], $said($of('294', null)));
        $this->assertSame([Settled::NOT_ENOUGH_TOLD, null, '0.000', true], $said($of('300', null)));
    }

    private static function kwd(string $amount): Money
    {
        return Money::of($amount, 'KWD');
    }

    private static function six(?string $amount): string
    {
        return (string) BigDecimal::of((string) $amount)->toScale(6);
    }
}
