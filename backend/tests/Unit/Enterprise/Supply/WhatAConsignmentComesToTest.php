<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Supply;

use App\Domain\Intelligence\Economics\BroughtIn;
use App\Domain\Intelligence\Supply\CostOfTheWay;
use App\Domain\Intelligence\Supply\WayCost;
use App\Domain\Intelligence\Supply\WayLine;
use App\Domain\Money\Money;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Worked out by hand first: the figures of the specification, two articles in one consignment, and what is no cost. */
final class WhatAConsignmentComesToTest extends TestCase
{
    #[Test]
    public function a_thousand_pieces_at_four_with_three_bills_come_to_5350_and_535_each(): void
    {
        $told = CostOfTheWay::of([self::line('a', '1000', '4000')], [
            self::bill('freight', '800', BroughtIn::BY_VALUE), self::bill('clearance', '300', BroughtIn::BY_VALUE), self::bill('other', '250', BroughtIn::BY_VALUE),
        ], 'USD', true);

        self::assertSame('5350.0000', self::plain($told->landed));
        self::assertSame('1350.0000', self::plain($told->added));
        self::assertSame('5.3500', self::plain($told->lines['a']['each']));
        self::assertNull($told->lines['a']['each_arrived']);
    }

    /** 100 has thirds: 1 of 3 and 2 of 3 by weight are 33.33 and 66.67, and nothing of it is lost. */
    #[Test]
    public function two_articles_share_a_bill_by_weight_and_by_value_to_the_last_digit(): void
    {
        $lines = [self::line('light', '10', '300', weight: '1'), self::line('heavy', '10', '100', weight: '2')];
        $told = CostOfTheWay::of($lines, [self::bill('freight', '100', BroughtIn::BY_WEIGHT), self::bill('insurance', '10', BroughtIn::BY_VALUE)], 'USD', true);

        // light: 300 + 33.33 + 7.50, heavy: 100 + 66.67 + 2.50
        self::assertSame(['340.8300', '169.1700'], [self::plain($told->lines['light']['landed']), self::plain($told->lines['heavy']['landed'])]);
        self::assertSame('510.0000', self::plain($told->landed));
    }

    #[Test]
    public function a_tax_that_comes_back_is_no_cost_and_one_nobody_said_it_of_is_named(): void
    {
        $told = CostOfTheWay::of([self::line('a', '10', '100')], [self::bill('tax', '5', null, back: true), self::bill('freight', '20', BroughtIn::BY_QUANTITY)], 'USD', true);
        self::assertSame(['120.0000', '5.0000', 'ok'], [self::plain($told->landed), self::plain($told->comesBack), $told->landed->state]);

        $asked = CostOfTheWay::of([self::line('a', '10', '100')], [self::bill('tax', '5', null), self::bill('freight', '20', BroughtIn::BY_QUANTITY)], 'USD', true);
        self::assertSame(['120.0000', 'estimated'], [self::plain($asked->landed), $asked->landed->state]);
        self::assertStringContainsString('tax', (string) $asked->landed->basis);
        self::assertCount(1, $asked->open);
    }

    #[Test]
    public function what_the_books_hold_already_is_told_apart_and_never_added_again(): void
    {
        $told = CostOfTheWay::of([self::line('a', '10', '100')], [self::bill('freight', '20', BroughtIn::BY_VALUE, inStock: true), self::bill('duty', '7', BroughtIn::BY_VALUE, inStock: false)], 'USD', true);

        self::assertSame(['127.0000', '7.0000', 'ok'], [self::plain($told->landed), self::plain($told->outsideTheBooks), $told->outsideTheBooks->state]);

        $silent = CostOfTheWay::of([self::line('a', '10', '100')], [self::bill('freight', '20', BroughtIn::BY_VALUE)], 'USD', true);
        self::assertSame(['20.0000', 'estimated'], [self::plain($silent->outsideTheBooks), $silent->outsideTheBooks->state]);
    }

    /** 1,000 sent, 800 came: while the rest is under way each costs 5; once it is over the 800 bear all 5,000. */
    #[Test]
    public function what_was_lost_on_the_way_is_borne_by_what_came_and_what_may_still_come_by_nobody(): void
    {
        $line = self::line('a', '1000', '4000', received: '800');
        $bills = [self::bill('freight', '1000', BroughtIn::BY_VALUE)];

        self::assertNull(CostOfTheWay::of([$line], $bills, 'USD', false)->lines['a']['each_arrived']);
        $over = CostOfTheWay::of([$line], $bills, 'USD', true);
        self::assertSame(['5.0000', '6.2500'], [self::plain($over->lines['a']['each']), self::plain($over->lines['a']['each_arrived'])]);
    }

    #[Test]
    public function a_bill_nobody_said_how_to_divide_is_in_the_whole_and_in_no_article(): void
    {
        $told = CostOfTheWay::of([self::line('a', '10', '100', weight: '1'), self::line('b', '10', '100')], [self::bill('freight', '20', BroughtIn::BY_WEIGHT), self::bill('other', '6', null)], 'USD', true);

        self::assertSame(['226.0000', '100.0000'], [self::plain($told->landed), self::plain($told->lines['a']['landed'])]);
        self::assertCount(2, $told->undivided);
        self::assertSame('estimated', $told->lines['a']['landed']->state);
    }

    #[Test]
    public function an_article_without_a_price_makes_the_whole_unknown_and_not_cheap(): void
    {
        $told = CostOfTheWay::of([self::line('a', '10', '100'), new WayLine('b', '5', null)], [self::bill('freight', '20', BroughtIn::BY_QUANTITY)], 'USD', true);

        self::assertFalse($told->landed->isAvailable());
        self::assertSame('20.0000', self::plain($told->added));
    }

    private static function line(string $key, string $quantity, string $value, ?string $received = null, ?string $weight = null): WayLine
    {
        return new WayLine($key, $quantity, Money::of($value, 'USD'), $received, $weight);
    }

    private static function bill(string $kind, string $amount, ?string $by, ?bool $back = null, ?bool $inStock = null): WayCost
    {
        return new WayCost($kind, $kind, $kind, $kind, Money::of($amount, 'USD'), $back, $inStock, $by);
    }

    private static function plain(object $figure): string
    {
        return (string) $figure->money()?->amount->toScale(4, RoundingMode::HalfUp);
    }
}
