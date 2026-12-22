<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxCurrency;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\TaxWorking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * One amount of every kind of tax this platform works out, done on paper first.
 *
 * Each of them lies exactly between two of the smallest units of its currency. That is where rounding
 * down, rounding to the even digit and rounding a rate before it is used all give another figure. The
 * rates and the amounts are invented.
 */
final class TaxByHandTest extends TestCase
{
    use DecidesWithoutADatabase;

    /**
     * The tax, its rate and what else its rule says, the currency and the amount; then what it is
     * charged on, the base and the tax.
     *
     * @return iterable<string, array{0: string, 1: string, 2: array<string, string>, 3: string, 4: string, 5: string, 6: string, 7: string}>
     */
    public static function amounts(): iterable
    {
        // 33.350 x 7 / 100 = 2.3345
        yield 'value added, on top of the price' => [TaxType::VAT, '7', [], 'KWD', '33.350', RateTerms::SALE_PRICE, '33.350', '2.335'];

        // 100.012 x 60 / 160 = 37.5045, and the rest is the price without it: 100.012 - 37.505.
        yield 'value added, inside the price' => [TaxType::VAT, '60', ['price_treatment' => RateTerms::INCLUSIVE], 'KWD', '100.012', RateTerms::SALE_PRICE, '62.507', '37.505'];

        // 33.50 x 7 / 100 = 2.345
        yield 'goods and services, in a currency of two places' => [TaxType::GST, '7', [], 'AED', '33.50', RateTerms::SALE_PRICE, '33.50', '2.35'];

        // 1,009.50 x 3 / 100 = 30.285
        yield 'sales' => [TaxType::SALES, '3', [], 'USD', '1009.50', RateTerms::SALE_PRICE, '1009.50', '30.29'];

        // 333.250 x 13 / 100 = 43.3225
        yield 'held back from what a supplier is paid' => [TaxType::WITHHOLDING, '13', [], 'KWD', '333.250', RateTerms::AMOUNT_PAID, '333.250', '43.323'];

        // 1,000.150 x 3 / 100 = 30.0045
        yield 'digital services' => [TaxType::DIGITAL_SERVICES, '3', [], 'KWD', '1000.150', RateTerms::SALE_PRICE, '1000.150', '30.005'];

        // 1,234.550 x 11 / 100 = 135.8005
        yield 'profit' => [TaxType::CORPORATE_INCOME, '11', [], 'KWD', '1234.550', RateTerms::TAXABLE_PROFIT, '1234.550', '135.801'];

        // 1,000 x 2.33345 / 100 = 23.3345. Rounded to 2.33 first, the rate would give 23.300.
        yield 'a rate finer than the currency' => [TaxType::VAT, '2.33345', [], 'KWD', '1000.000', RateTerms::SALE_PRICE, '1000.000', '23.335'];

        // A credit note gives back what the sale was charged, to the last unit.
        yield 'what was sold and taken back' => [TaxType::VAT, '7', [], 'KWD', '-33.350', RateTerms::SALE_PRICE, '-33.350', '-2.335'];
    }

    /** @param  array<string, string>  $terms */
    #[Test]
    #[DataProvider('amounts')]
    public function it_comes_to_what_it_comes_to_on_paper(string $tax, string $rate, array $terms, string $currency, string $amount, string $chargedOn, string $base, string $comesTo): void
    {
        $working = TaxWorking::of(
            [['amount' => $amount, 'code' => $currency, 'date' => '2026-02-10']],
            ['kind' => 'invented', 'count' => 1, 'ids' => [1]],
            TaxCurrency::ofTheBooks($currency, '2026-03-31'),
            RateTerms::of(['rate' => $rate, 'unit' => 'percent', 'tax' => $tax] + $terms, $tax),
            $rate,
            ['rule_key' => 'invented.rate', 'rule_version_id' => 1, 'pack_version' => '2026.01', 'title' => 'An invented rate', 'title_ar' => 'نسبة مخترعة'],
        );

        self::assertInstanceOf(TaxWorking::class, $working);
        self::assertSame([$chargedOn, $base, $comesTo], [$working->steps['charged_on'], $working->steps['base'], $working->steps['tax']]);
        self::assertSame($comesTo, $working->tax->toResponseString());

        // Kept as text and done again, it is the same to the last digit.
        $kept = json_decode((string) json_encode($working->steps, JSON_THROW_ON_ERROR), true);
        self::assertSame($working->steps, TaxWorking::again($kept)->steps);
    }

    /** A tax that is worked out here and nowhere by hand is a figure nobody has checked. */
    #[Test]
    public function every_tax_that_is_worked_out_is_done_by_hand_above(): void
    {
        $byHand = array_values(array_unique(array_column(iterator_to_array(self::amounts()), 0)));

        self::assertEqualsCanonicalizing([...TaxType::ESTIMABLE, TaxType::CORPORATE_INCOME], $byHand);

        // Nothing read from the books is a base for these two, so there is no figure to check.
        self::assertEqualsCanonicalizing([TaxType::PAYROLL, TaxType::CUSTOMS], array_values(array_diff(TaxType::ALL, $byHand)));
    }
}
