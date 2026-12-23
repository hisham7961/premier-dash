<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\ProfitBand;
use App\Domain\Legal\Tax\ProfitBands;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxCurrency;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\TaxWorking;
use App\Domain\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * A tax charged on a profit in bands, done on paper first. The bands and the rates are invented.
 */
final class ProfitBandsByHandTest extends TestCase
{
    use DecidesWithoutADatabase;

    /** @return iterable<string, array{0: array<string, string>, 1: string, 2: list<string>, 3: string}> */
    public static function profits(): iterable
    {
        $two = ['0-10000:KWD' => '0', '10000-:KWD' => '9.25'];

        // Nothing on the first 10,000. 9.25 in every hundred of 9,938.28 is 919.2909, and not the
        // 1,844.2909 of the whole profit.
        yield 'into the upper band' => [$two, '19938.28', ['10000', '9938.280'], '919.291'];
        yield 'within the first' => [$two, '9999.999', ['9999.999', '0'], '0.000'];
        yield 'to the end of the first exactly' => [$two, '10000', ['10000.000', '0.000'], '0.000'];

        // 40,000 at 5 is 2,000 and 10,000.1 at 12.5 is 1,250.0125.
        yield 'through three' => [['0-10000:KWD' => '0', '10000-50000:KWD' => '5', '50000-:KWD' => '12.5'], '60000.1', ['10000', '40000', '10000.100'], '3250.013'];

        // 2.3345 and 3.0015 make 5.336. Rounded each on its own they would make 5.337.
        yield 'added up before it is rounded' => [['0-33.35:KWD' => '7', '33.35-:KWD' => '9'], '66.70', ['33.35', '33.350'], '5.336'];
    }

    /**
     * @param  array<string, string>  $bands
     * @param  list<string>  $parts
     */
    #[Test]
    #[DataProvider('profits')]
    public function each_part_is_charged_at_the_rate_of_its_own_band(array $bands, string $profit, array $parts, string $comesTo): void
    {
        // Written from the top down, because the order the rules are kept in says nothing.
        $read = $this->bands(array_reverse($bands));
        self::assertInstanceOf(ProfitBands::class, $read);
        self::assertNull($read->whyNot(Money::of($profit, 'KWD'), '2026-01-01', '2026-12-31'));

        $working = TaxWorking::inBands(
            [['amount' => $profit, 'code' => 'KWD', 'date' => '2026-12-31']], ['kind' => 'invented', 'count' => 1],
            TaxCurrency::ofTheBooks('KWD', '2026-12-31'), $read,
        );

        self::assertInstanceOf(TaxWorking::class, $working);
        self::assertSame($comesTo, $working->tax->toResponseString());
        self::assertSame(array_values($bands), array_column($working->steps['bands'], 'rate'));

        foreach ($parts as $at => $part) {
            self::assertSame(0, bccomp($part, $working->steps['bands'][$at]['part'], 6), $part);
        }

        // Kept as text and done again, it is the same to the last digit.
        $kept = json_decode((string) json_encode($working->steps, JSON_THROW_ON_ERROR), true);
        self::assertSame($working->steps, TaxWorking::again($kept)->steps);
        self::assertTrue(TaxWorking::stillGivesItsFigures($kept));
    }

    /** @return iterable<string, array{0: array<string, string>, 1: string, 2: string, 3: string, 4: string}> */
    public static function holes(): iterable
    {
        yield 'only the upper band is approved' => [['10000-:KWD' => '9'], '5000', Unavailable::NO_RATE_RULE_IN_FORCE, 'the first 10,000 KWD of the profit', 'أول 10,000 KWD من الربح'];
        yield 'nothing above the last' => [['0-10000:KWD' => '0'], '15000', Unavailable::NO_RATE_RULE_IN_FORCE, 'the profit above 10,000 KWD', 'ما زاد من الربح على 10,000 KWD'];
        yield 'a hole between two' => [['0-10000:KWD' => '0', '20000-:KWD' => '9'], '15000', Unavailable::NO_RATE_RULE_IN_FORCE, 'the profit from 10,000 KWD to 20,000 KWD', 'الربح من 10,000 KWD إلى 20,000 KWD'];
        yield 'two for one part' => [['0-10000:KWD' => '0', '8000-:KWD' => '9'], '15000', Unavailable::RATE_NOT_SETTLED, 'different rates for the same part', 'نسبتين مختلفتين'];
        yield 'bands of another currency' => [['0-10000:AED' => '0', '10000-:AED' => '9'], '15000', Unavailable::UNITS_DO_NOT_CONVERT, 'AED', 'AED'];
    }

    /** @param  array<string, string>  $bands */
    #[Test]
    #[DataProvider('holes')]
    public function bands_that_do_not_add_up_give_no_figure_and_say_which_part(array $bands, string $profit, string $reason, string $said, string $saidAr): void
    {
        $why = $this->bands($bands)->whyNot(Money::of($profit, 'KWD'), '2026-01-01', '2026-12-31');

        self::assertInstanceOf(Metric::class, $why);
        self::assertSame($reason, $why->reason);
        self::assertStringContainsString($said, (string) $why->detail);
        self::assertStringContainsString($saidAr, (string) $why->detailAr);
    }

    /** A hole nobody's profit reaches is no hole in this year's tax. */
    #[Test]
    public function what_the_profit_does_not_reach_need_not_be_spoken_for(): void
    {
        $bands = $this->bands(['0-10000:KWD' => '5']);

        self::assertNull($bands->whyNot(Money::of('9000', 'KWD'), '2026-01-01', '2026-12-31'));
        self::assertNull($bands->whyNot(Money::of('-9000', 'KWD'), '2026-01-01', '2026-03-31'), 'nothing is charged on a loss, whichever band it would have been in');
    }

    #[Test]
    public function a_band_is_for_a_year_and_is_not_set_against_a_part_of_one(): void
    {
        $bands = $this->bands(['0-10000:KWD' => '0', '10000-:KWD' => '9']);

        self::assertNull($bands->whyNot(Money::of('15000', 'KWD'), '2026-04-01', '2027-03-31'), 'a year that does not begin in January is a year');
        self::assertStringContainsString('Choose a whole year', (string) $bands->whyNot(Money::of('15000', 'KWD'), '2026-01-01', '2026-11-30')?->detail);

        // One rate on all of a profit is the same share of a month's.
        self::assertNull(ProfitBands::of([$this->rate(null, '9', 1)])->whyNot(Money::of('15000', 'KWD'), '2026-01-01', '2026-01-31'));
    }

    #[Test]
    public function one_rate_written_in_two_packs_is_read_once(): void
    {
        $bands = ProfitBands::of([$this->rate('taxable_profit:0-:KWD', '9', 1), $this->rate('taxable_profit:0.00-:KWD', '9.0', 2)]);

        self::assertInstanceOf(ProfitBands::class, $bands);
        self::assertSame([1], array_column($bands->rates, 'rule_version_id'));
    }

    #[Test]
    public function what_cannot_be_read_as_a_part_of_the_profit_is_never_charged_on_all_of_it(): void
    {
        foreach (['taxable_profit:375000:AED', 'taxable_profit:20-10:AED', 'taxable_profit:10-20', 'net income'] as $basis) {
            $read = ProfitBands::of([$this->rate($basis, '9', 1)]);

            self::assertInstanceOf(Metric::class, $read, $basis);
            self::assertSame(Unavailable::RATE_NOT_SETTLED, $read->reason);
        }

        $turnover = ProfitBands::of([$this->rate(null, '1', 1, ['taxable_base' => RateTerms::TURNOVER])]);
        self::assertInstanceOf(Metric::class, $turnover);
        self::assertSame(Unavailable::BASE_NOT_MIRRORED, $turnover->reason);
    }

    #[Test]
    public function a_band_that_cannot_be_read_is_refused_as_it_is_written(): void
    {
        $said = static fn (array $outcome): array => RuleOutcome::problemsWith(RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', ...$outcome]);

        self::assertSame([], $said(['tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:0-10000:KWD']));
        self::assertContains('a_band_of_the_profit_cannot_be_read:basis', $said(['tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:10000-0:KWD']));
        self::assertContains('a_band_of_the_profit_is_for_the_tax_on_it:basis', $said(['tax' => TaxType::VAT, 'basis' => 'taxable_profit:0-10000:KWD']));
    }

    /** @param  array<string, string>  $bands  the ends of each, and its rate */
    private function bands(array $bands): ProfitBands|Metric
    {
        $number = 0;
        $rates = [];

        foreach ($bands as $ends => $percent) {
            $rates[] = $this->rate(RateTerms::TAXABLE_PROFIT.':'.$ends, $percent, ++$number);
        }

        return ProfitBands::of($rates);
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, mixed>
     */
    private function rate(?string $basis, string $percent, int $number, array $more = []): array
    {
        self::assertTrue($basis === null || ProfitBand::isNamedIn($basis) || $basis === 'net income');

        return [
            'rate' => $percent, 'rule_key' => 'invented.'.$number, 'rule_version_id' => $number, 'pack_version' => '2026.01',
            'title' => 'Invented rate '.$number, 'title_ar' => 'نسبة مخترعة '.$number, 'relief' => null,
            'terms' => RateTerms::of(array_filter([
                'rate' => $percent, 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => $basis, ...$more,
            ], static fn (?string $value): bool => $value !== null), TaxType::CORPORATE_INCOME),
        ];
    }
}
