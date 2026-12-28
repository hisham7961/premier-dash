<?php

declare(strict_types=1);

namespace Tests\Feature\Budgeting;

use App\Domain\Budgeting\DifferenceParts;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The parts of a difference and what nobody can explain are together the difference, each to the last decimal. */
final class WhatADifferenceIsMadeOfTest extends TestCase
{
    private const array OVER = ['passed' => 30, 'all' => 30];

    #[Test]
    public function without_anything_known_all_of_it_is_not_explained(): void
    {
        $this->assertSame(['not_explained' => '7'], $this->parts('50', '57'));
        $this->assertSame([], $this->parts('50', '50'));
    }

    #[Test]
    public function number_price_and_rate_each_stand_for_themselves(): void
    {
        // 100 pieces at 2 were planned. 110 came at 2.1 of the plan's money, and the rate made 231 of it 240.
        $this->assertSame(['rate' => '9', 'number' => '20', 'price' => '11'], $this->parts('200', '240', atPlanRates: '231', pieces: ['planned' => '100', 'actual' => '110']));
        // With a rate that is not known, what a piece cost more cannot be told from what the rate did.
        $this->assertSame(['number' => '20', 'not_explained' => '20'], $this->parts('200', '240', pieces: ['planned' => '100', 'actual' => '110']));
    }

    #[Test]
    public function other_pieces_than_planned_are_a_mix_only_where_the_kinds_are_the_whole(): void
    {
        $kinds = [['planned' => '100', 'pieces' => '50', 'counted' => '20'], ['planned' => '300', 'pieces' => '50', 'counted' => '80']];
        // As many as planned, more of those at 6 and fewer of those at 2: 520 instead of 400, and 10 more for dearer ones.
        $this->assertSame(['mix' => '120', 'price' => '10'], $this->parts('400', '530', atPlanRates: '530', pieces: ['planned' => '100', 'actual' => '100'], kinds: $kinds));
        $kinds[1]['counted'] = '79';
        $this->assertSame(['price' => '130'], $this->parts('400', '530', atPlanRates: '530', pieces: ['planned' => '100', 'actual' => '100'], kinds: $kinds));
    }

    #[Test]
    public function days_that_have_not_come_are_no_saving(): void
    {
        $this->assertSame(['day' => '-20', 'not_explained' => '5'], $this->parts('30', '15', days: ['passed' => 10, 'all' => 30]));
    }

    /** @return array<string, string> */
    private function parts(string $planned, string $actual, array $days = self::OVER, ?string $atPlanRates = null, ?array $pieces = null, array $kinds = []): array
    {
        $parts = array_column(DifferenceParts::of(Money::of($planned, 'KWD'), Money::of($actual, 'KWD'), $days, $atPlanRates === null ? null : Money::of($atPlanRates, 'KWD'), $pieces, $kinds), 'amount', 'part');
        $sum = array_reduce($parts, static fn (BigDecimal $sum, $one): BigDecimal => $sum->plus($one->money()->amount), BigDecimal::zero());
        $this->assertTrue($sum->isEqualTo(BigDecimal::of($actual)->minus($planned)));

        return array_map(static fn ($one): string => (string) $one->money()->amount->strippedOfTrailingZeros(), $parts);
    }
}
