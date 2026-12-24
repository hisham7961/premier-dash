<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\Comparable;

use App\Domain\Intelligence\Comparable\ComparablePrices;
use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Intelligence\Comparable\PricePair;
use App\Domain\Intelligence\Comparable\StatedPrice;
use App\Domain\Money\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** When two prices compare, on which basis, and when they do not. Worked by hand. */
final class ComparablePricesTest extends TestCase
{
    // The places of a currency are read from the database.
    use RefreshDatabase;

    /** @return array<string, array{string, ?string, int|string|null}> */
    public static function sizes(): array
    {
        return [
            'a pack in Arabic' => ['ماء 500 مل عبوة 12', Measure::VOLUME, 12],
            'a multiplied size' => ['Shampoo 2 x 250 ml', Measure::VOLUME, 2],
            'one size' => ['Soap 125 g', Measure::MASS, 1],
            'none' => ['Plain soap', null, null],
        ];
    }

    #[Test]
    #[DataProvider('sizes')]
    public function a_size_is_read_from_the_words(string $words, ?string $kind, ?int $pack): void
    {
        $this->assertSame([$kind, $pack], [Measure::in($words)?->kind, Measure::in($words)?->pack]);
    }

    #[Test]
    public function another_size_is_compared_by_what_a_hundred_cost(): void
    {
        // 2.000 for 250 ml is 0.800 for 100 ml, and 3.600 for 500 ml is 0.720. That is a tenth less.
        $pair = $this->between(self::price('2.000', 'Shampoo 250 ml'), self::price('3.600', 'Shampoo 500 ml'));

        $this->assertSame(['per_100_ml', '0.800', '0.720', '-10.0'], [$pair->basis, $pair->ours?->toResponseString(), $pair->theirs?->toResponseString(), $pair->percent]);
    }

    #[Test]
    public function a_plan_is_compared_by_the_month(): void
    {
        // 60 a year are 5 a month, beside 4 a month: a quarter more.
        $pair = $this->between(self::price('4.000', null, ['period' => 'month']), self::price('60.000', null, ['period' => 'year']));

        $this->assertSame(['per_month', '5.000', '25.0'], [$pair->basis, $pair->theirs?->toResponseString(), $pair->percent]);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string}> */
    public static function whatDoesNotCompare(): array
    {
        return [
            'tax in one and not in the other' => [['tax' => 'included'], ['tax' => 'excluded'], 'tax_differs'],
            'another country' => [['place' => 'OM'], ['place' => 'AE'], 'markets_differ'],
            'half a year between them' => [['on' => '2027-01-10'], ['on' => '2026-07-01'], 'too_far_apart_in_time'],
            'a price that was read once and does not fit' => [[], ['isSure' => false], 'price_in_doubt'],
            'delivery in one, and nobody says what it costs in the other' => [['shipping' => 'included'], ['shipping' => 'extra'], 'shipping_differs'],
            'a currency without a rate' => [[], ['currency' => 'USD'], 'no_rate'],
        ];
    }

    /**
     * @param  array<string, mixed>  $ours
     * @param  array<string, mixed>  $theirs
     */
    #[Test]
    #[DataProvider('whatDoesNotCompare')]
    public function where_two_prices_do_not_compare_there_is_a_reason_and_no_figure(array $ours, array $theirs, string $why): void
    {
        $pair = $this->between(self::price('2.000', 'Soap 100 g', $ours), self::price('2.000', 'Soap 100 g', $theirs));

        $this->assertFalse($pair->compares());
        $this->assertContains($why, $pair->why);
        $this->assertNull($pair->percent);
    }

    #[Test]
    public function what_nobody_states_weakens_a_comparison_and_is_said(): void
    {
        $pair = $this->between(self::price('2.000', 'Soap 100 g', ['place' => 'OM', 'tax' => 'included']), self::price('2.000', 'Soap 100 g'));

        $this->assertTrue($pair->compares());
        $this->assertSame('0.0', $pair->percent);
        $this->assertEqualsCanonicalizing(['place_not_stated', 'tax_not_stated', 'shipping_not_stated'], $pair->limits);
    }

    #[Test]
    public function weight_and_volume_do_not_compare(): void
    {
        $this->assertContains('units_differ', $this->between(self::price('2.000', 'Soap 100 g'), self::price('2.000', 'Soap 100 ml'))->why);
    }

    #[Test]
    public function one_price_far_from_the_others_does_not_move_the_middle(): void
    {
        $among = ComparablePrices::among(array_map(static fn (string $one): Money => Money::of($one, 'OMR'), ['a' => '1.000', 'b' => '1.200', 'c' => '1.100', 'd' => '9.000']));

        $this->assertSame(['1.100', '1.000', '1.200', 3, ['d']], [$among['middle']?->toResponseString(), $among['low']?->toResponseString(), $among['high']?->toResponseString(), $among['counted'], $among['far_off']]);
    }

    private function between(StatedPrice $ours, StatedPrice $theirs): PricePair
    {
        return app(ComparablePrices::class)->between($ours, $theirs, 'OMR', null);
    }

    /** @param  array<string, mixed>  $with */
    private static function price(string $amount, ?string $size, array $with = []): StatedPrice
    {
        return new StatedPrice(
            Money::of($amount, $with['currency'] ?? 'OMR'), $with['on'] ?? '2027-01-10', Measure::in($size), $with['period'] ?? null, $with['place'] ?? null,
            $with['tax'] ?? 'unknown', $with['shipping'] ?? 'unknown', isSure: $with['isSure'] ?? true,
        );
    }
}
