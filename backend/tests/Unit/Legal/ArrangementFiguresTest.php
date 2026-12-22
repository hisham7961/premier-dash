<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\CrossBorder\ArrangementFigures;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Money\Money;
use App\Models\IntercompanyAllocationShare;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an agreement comes to, checked against figures worked out by hand.
 */
final class ArrangementFiguresTest extends TestCase
{
    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $movements
     */
    #[Test]
    #[DataProvider('loans')]
    public function interest_is_what_was_owed_each_day_at_the_agreed_rate(string $dayCount, string $rate, array $movements, string $from, string $to, string $expected, string $owed): void
    {
        $figures = ArrangementFigures::interest($this->loan($dayCount, $rate, $movements), CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        // Six places are carried and the last three are nothing: it was rounded to the fils, once.
        self::assertSame($expected.'000', $figures['total']->money()?->toDecimalString());
        self::assertTrue($figures['total']->isEstimated());
        self::assertSame($owed, $figures['outstanding']->money()?->rounded()->toDecimalString());

        // The stretches are the figure, taken apart.
        $sum = array_reduce($figures['stretches'], static fn (Money $sum, array $one): Money => $sum->plus($one['interest']), Money::zero('KWD'));
        self::assertSame($expected, $sum->rounded()->toDecimalString());
    }

    /** @return iterable<string, array<int, mixed>> */
    public static function loans(): iterable
    {
        $drawn = [['draw', '2026-01-01', '100000']];

        // 100,000 × 5% for 365 days of 365.
        yield 'a whole year' => ['actual_365', '5', $drawn, '2026-01-01', '2026-12-31', '5000.000', '100000.000'];

        // 100,000 × 5% × 31 / 365 = 424.6575…
        yield 'one month over a year of 365' => ['actual_365', '5', $drawn, '2026-01-01', '2026-01-31', '424.658', '100000.000'];

        // 100,000 × 5% × 31 / 360 = 430.5555…
        yield 'the same month over a year of 360' => ['actual_360', '5', $drawn, '2026-01-01', '2026-01-31', '430.556', '100000.000'];

        // 100,000 × 5% × 30 / 360 = 416.6666…, whatever the month.
        yield 'the same month counted as thirty days' => ['thirty_360', '5', $drawn, '2026-01-01', '2026-01-31', '416.667', '100000.000'];

        // 100,000 for 59 days, then 60,000 for 31: (5,900,000 + 1,860,000) × 5% / 365 = 1,063.0136…
        yield 'what is repaid stops bearing interest that day' => [
            'actual_365', '5', [['draw', '2026-01-01', '100000'], ['repayment', '2026-03-01', '40000']], '2026-01-01', '2026-03-31', '1063.014', '60000.000',
        ];

        // 50,000 for 9 days and 80,000 for 22: (450,000 + 1,760,000) × 5% / 365 = 302.7397…
        yield 'a second sum bears interest from the day it is drawn' => [
            'actual_365', '5', [['draw', '2025-06-01', '50000'], ['draw', '2026-01-10', '30000']], '2026-01-01', '2026-01-31', '302.740', '80000.000',
        ];

        yield 'nothing is owed on a loan that was repaid before the period' => [
            'actual_365', '5', [['draw', '2025-01-01', '50000'], ['repayment', '2025-12-31', '50000']], '2026-01-01', '2026-01-31', '0.000', '0.000',
        ];

        yield 'a loan at no interest costs nothing and is still owed' => ['actual_365', '0', $drawn, '2026-01-01', '2026-12-31', '0.000', '100000.000'];

        // The loan ends on the fifteenth: 100,000 × 5% × 15 / 365 = 205.4794…
        yield 'interest stops with the agreement' => ['actual_365:2026-01-15', '5', $drawn, '2026-01-01', '2026-01-31', '205.479', '100000.000'];
    }

    /**
     * Two sums a binary fraction gets wrong. 1,000,000.15 at 7.3% for a year of 365 days is
     * 73,000.01095, and 9,007,199,254,740,993 is the first whole number a double cannot hold.
     */
    #[Test]
    public function intercompany_loan_interest_uses_no_float(): void
    {
        $year = [CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31')];

        self::assertSame('73000.011000', ArrangementFigures::interest(
            $this->loan('actual_365', '7.3', [['draw', '2026-01-01', '1000000.15']]), ...$year,
        )['total']->money()?->toDecimalString());

        self::assertSame('9007199254740993.000000', ArrangementFigures::interest(
            $this->loan('actual_365', '100', [['draw', '2026-01-01', '9007199254740993']]), ...$year,
        )['total']->money()?->toDecimalString());

        // Three stretches that each round up on their own would come to a fils too much.
        $figures = ArrangementFigures::interest($this->loan('actual_365', '3.65', [
            ['draw', '2026-01-01', '15'], ['draw', '2026-01-02', '10'], ['repayment', '2026-01-03', '10'],
        ]), $year[0], CarbonImmutable::parse('2026-01-03'));

        // 15, 25 and 15 for a day each at a ten-thousandth a day: 0.0055, which is 0.006 once.
        self::assertSame('0.006000', $figures['total']->money()?->toDecimalString());
        self::assertSame(['0.002', '0.002', '0.002'], array_map(
            static fn (array $one): string => $one['interest']->rounded()->toDecimalString(), $figures['stretches'],
        ));
    }

    #[Test]
    public function a_loan_nobody_drew_has_no_interest_to_state(): void
    {
        $figures = ArrangementFigures::interest($this->loan('actual_365', '5', []), CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));

        self::assertSame(Metric::UNAVAILABLE, $figures['total']->state);
        self::assertNull($figures['total']->value);
        self::assertSame(Metric::UNAVAILABLE, $figures['outstanding']->state);
        self::assertStringContainsString('drawn', (string) $figures['total']->detail);
    }

    #[Test]
    #[DataProvider('prices')]
    public function a_fee_is_what_was_agreed_of_what_was_recorded(string $basis, ?string $rate, string $kind, string $amount, string $expected, bool $isWorkedOut): void
    {
        $row = $this->arrangement(CrossBorderVocabulary::MANAGEMENT_FEE, ['price_basis' => $basis, 'price_rate_percent' => $rate], [[$kind, '2026-03-31', $amount]]);
        $total = ArrangementFigures::charges($row, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'))['total'];

        self::assertSame($expected, $total->money()?->rounded()->toDecimalString());
        self::assertSame($isWorkedOut, $total->isEstimated());
    }

    /** @return iterable<string, array<int, mixed>> */
    public static function prices(): iterable
    {
        yield 'a fee as it was agreed' => ['fixed', null, 'fixed_fee', '1250.5', '1250.500', false];
        yield 'the cost and a margin on it' => ['cost_plus', '7.5', 'price_base', '10000.333', '10750.358', true];
        yield 'a share of the revenue' => ['share_of_revenue', '2.25', 'price_base', '123456.789', '2777.778', true];
        yield 'a share of the sales' => ['share_of_sales', '6', 'price_base', '50', '3.000', true];
    }

    #[Test]
    public function what_was_recorded_outside_the_period_is_not_in_it(): void
    {
        $row = $this->arrangement(CrossBorderVocabulary::ROYALTY, ['price_basis' => 'share_of_sales', 'price_rate_percent' => '5'], [
            ['price_base', '2026-03-31', '1000'], ['price_base', '2026-06-30', '2000'],
        ]);
        $quarter = ArrangementFigures::due($row, CarbonImmutable::parse('2026-04-01'), CarbonImmutable::parse('2026-06-30'));
        $later = ArrangementFigures::due($row, CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-09-30'));

        self::assertSame('100.000', $quarter->money()?->rounded()->toDecimalString());
        self::assertSame(Metric::UNAVAILABLE, $later->state, 'a quarter in which nobody recorded a sale has no royalty, and not a royalty of nothing');
    }

    #[Test]
    public function a_shared_cost_is_split_to_the_last_decimal_and_the_shares_add_up(): void
    {
        $entry = new IntercompanyArrangementEntry(['kind' => 'pooled_cost', 'amount' => '100']);
        $entry->setRelation('shares', collect([['1', null], ['1', 7], ['1', 8]])->map(static function (array $one, int $i): IntercompanyAllocationShare {
            $share = new IntercompanyAllocationShare(['quantity' => $one[0], 'related_party_id' => $one[1]]);
            $share->forceFill(['id' => $i + 1]);

            return $share;
        }));

        $shares = ArrangementFigures::allocation($entry, 'KWD');

        self::assertSame(['33.333', '33.334', '33.333'], array_map(static fn (array $one): string => $one['amount']->rounded()->toDecimalString(), $shares));
        self::assertSame('100.000', array_reduce($shares, static fn (Money $sum, array $one): Money => $sum->plus($one['amount']), Money::zero('KWD'))->rounded()->toDecimalString());

        // Each one says what it was counted from.
        self::assertSame([null, 7, 8], array_column($shares, 'party_id'));
        self::assertSame(['1', '3', '33.33'], [$shares[1]['quantity'], $shares[1]['of'], $shares[1]['percent']]);
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $movements */
    private function loan(string $dayCount, string $rate, array $movements): IntercompanyArrangement
    {
        [$convention, $end] = [...explode(':', $dayCount), null];

        return $this->arrangement(CrossBorderVocabulary::LOAN, [
            'day_count' => $convention, 'annual_rate_percent' => $rate, 'principal' => '100000', 'effective_to' => $end,
        ], $movements);
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  list<array{0: string, 1: string, 2: string}>  $entries
     */
    private function arrangement(string $kind, array $terms, array $entries): IntercompanyArrangement
    {
        $row = new IntercompanyArrangement([
            'kind' => $kind, 'currency_code' => 'KWD', 'effective_from' => '2025-01-01', 'effective_to' => null,
            'price_basis' => null, 'price_rate_percent' => null, 'annual_rate_percent' => null, 'day_count' => null, ...$terms,
        ]);

        return $row->setRelation('entries', collect($entries)->map(static function (array $one, int $i): IntercompanyArrangementEntry {
            $entry = new IntercompanyArrangementEntry([
                'kind' => $one[0], 'entry_on' => $one[1], 'amount' => (string) BigDecimal::of($one[2]), 'period_from' => null, 'period_to' => null,
            ]);
            $entry->forceFill(['id' => $i + 1]);

            return $entry;
        }));
    }
}
