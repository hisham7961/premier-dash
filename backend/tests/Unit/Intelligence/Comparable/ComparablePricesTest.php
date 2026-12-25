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
            'one that is given with one' => ['Rose shampoo 250 ml 1+1 free', Measure::VOLUME, 2],
            'two bought and one given' => ['Buy 2 get 1 free, soap 100 g', Measure::MASS, 3],
            'a word for two' => ['Rose shampoo 250 ml twin pack', Measure::VOLUME, 2],
            'one that is given with one, in Arabic' => ['شامبو الورد 250 مل 1+1 مجانا', Measure::VOLUME, 2],
            'bought and got, in Arabic' => ['اشتر 1 واحصل على 1 مجاناً، شامبو 250 مل', Measure::VOLUME, 2],
            'the dual of Arabic' => ['شامبو الورد 250 مل عبوتين', Measure::VOLUME, 2],
            'tablets in two boxes' => ['Vitamin 500 mg 30 tablets 1+1', Measure::MASS, 60],
            'a second one at half its price' => ['Rose shampoo 250 ml buy 1 get 1 50% off', null, null],
            'a word that may mean two' => ['Rose shampoo duo 250 ml', null, null],
            'the factor of a sunscreen' => ['Sun cream SPF 50+ 40 ml', Measure::VOLUME, 1],
            'letters and numbers of a formula' => ['Omega 3+6+9 60 capsules', Measure::COUNT, 1],
            'pieces of a pack' => ['Wipes, pack of 12 pieces', Measure::COUNT, 1],
            'users of a plan' => ['Business for 5 users with 100 GB', Measure::SEATS, 1],
            'a price for each user' => ['Price per user / month: 5 KWD', Measure::SEATS, 1],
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
    public function a_size_that_is_stated_apart_is_read_together_with_what_the_name_sells(): void
    {
        $this->assertSame('500', (string) Measure::ofAnArticle('250 ml', 'Rose shampoo 250 ml 1+1 free')?->whole());
        $this->assertSame('6000', (string) Measure::ofAnArticle('6 l', 'Water 500 ml pack of 12')?->whole());
        $this->assertNull(Measure::ofAnArticle('250 ml', 'Rose shampoo twin pack'));
        // 250+50 ml are 300 ml.
        $this->assertSame('300', (string) Measure::ofAnArticle(null, 'Rose shampoo 250+50 ml')?->whole());
    }

    #[Test]
    public function plans_for_unlike_numbers_of_users_are_compared_by_the_user_and_the_month(): void
    {
        // 50 a month for fifty are 1 each; 120 a year for five are 2 each and month: twice as much.
        $pair = $this->between(self::price('50.000', '50 users', ['period' => 'month']), self::price('120.000', '5 users', ['period' => 'year']));
        $this->assertSame(['per_seat.per_month', '1.000', '2.000', '100.0'], [$pair->basis, $pair->ours?->toResponseString(), $pair->theirs?->toResponseString(), $pair->percent]);

        $this->assertContains('size_not_stated', $this->between(self::price('50.000', '50 users', ['period' => 'month']), self::price('10.000', null, ['period' => 'month']))->why);
        $this->assertContains('units_differ', $this->between(self::price('50.000', '50 users', ['period' => 'month']), self::price('10.000', '100 GB', ['period' => 'month']))->why);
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
    public function two_prices_in_one_currency_need_no_rate(): void
    {
        $sar = ['currency' => 'SAR'];
        $pair = $this->between(self::price('20.00', 'Soap 100 g', $sar), self::price('25.00', 'Soap 100 g', $sar));

        $this->assertSame([[], '20.00', '25.00', 'SAR', '25.0'], [$pair->why, $pair->ours?->toResponseString(), $pair->theirs?->toResponseString(), $pair->theirs?->currency, $pair->percent]);
        $this->assertContains('no_rate', $this->between(self::price('20.00', 'Soap 100 g', $sar), self::price('5.00', 'Soap 100 g', ['currency' => 'USD']))->why);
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
