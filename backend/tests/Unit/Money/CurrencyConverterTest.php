<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\CurrencyRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Conversion must fail loudly rather than quietly assume parity.
 *
 * A converter that falls back to 1.0 when it cannot find a rate turns 100,000 Saudi riyals into
 * 100,000 Kuwaiti dinars — roughly an eightfold overstatement — and reports it as fact. The
 * tests here are mostly about what the converter refuses to do.
 */
final class CurrencyConverterTest extends TestCase
{
    use RefreshDatabase;

    private CurrencyConverter $converter;

    private int $connectionId;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;   // currency KWD
        $this->converter = CurrencyConverter::make();
    }

    #[Test]
    public function a_missing_rate_throws_instead_of_assuming_parity(): void
    {
        $this->expectException(MissingExchangeRateException::class);

        $this->converter->convert(
            Money::of('100000', 'SAR'),
            'KWD',
            CarbonImmutable::parse('2026-06-15'),
        );
    }

    #[Test]
    public function it_reports_in_advance_whether_a_conversion_is_possible(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        self::assertFalse($this->converter->canConvert('SAR', 'KWD', $date));

        $this->rate('SAR', 'KWD', '8.1500', $date);

        // A fresh instance, because an instance memoises its lookups — see the next test.
        self::assertTrue(CurrencyConverter::make()->canConvert('SAR', 'KWD', $date));
    }

    #[Test]
    public function a_missing_rate_is_remembered_for_the_life_of_one_instance_only(): void
    {
        // The memo keeps a single report from issuing the same failing lookup once per row.
        // It must not outlive the request: the container binds the converter as `scoped`, so a
        // queue worker running for hours gets a new one per job and picks up rates that have
        // since synced. This test pins both halves of that contract.
        $date = CarbonImmutable::parse('2026-06-15');

        self::assertFalse($this->converter->canConvert('SAR', 'KWD', $date));

        $this->rate('SAR', 'KWD', '8.1500', $date);

        self::assertFalse(
            $this->converter->canConvert('SAR', 'KWD', $date),
            'The same instance should still report the rate as missing.',
        );
        self::assertTrue(
            CurrencyConverter::make()->canConvert('SAR', 'KWD', $date),
            'A new instance should see the rate that has since been stored.',
        );
    }

    #[Test]
    public function it_converts_using_the_rate_for_the_transaction_date(): void
    {
        // Odoo stores rates as units of the foreign currency per unit of the company currency.
        $this->rate('SAR', 'KWD', '8.0000', CarbonImmutable::parse('2026-06-15'));

        $result = $this->converter->convert(
            Money::of('800', 'SAR'),
            'KWD',
            CarbonImmutable::parse('2026-06-15'),
        );

        self::assertSame('KWD', $result->currency);
        self::assertSame('100.000', $result->toResponseString());
    }

    #[Test]
    public function the_same_amount_converts_differently_on_two_dates(): void
    {
        $this->rate('SAR', 'KWD', '8.0000', CarbonImmutable::parse('2026-06-01'));
        $this->rate('SAR', 'KWD', '10.0000', CarbonImmutable::parse('2026-07-01'));

        $june = $this->converter->convert(Money::of('800', 'SAR'), 'KWD', CarbonImmutable::parse('2026-06-01'));
        $july = $this->converter->convert(Money::of('800', 'SAR'), 'KWD', CarbonImmutable::parse('2026-07-01'));

        self::assertSame('100.000', $june->toResponseString());
        self::assertSame('80.000', $july->toResponseString());
    }

    #[Test]
    public function a_rate_far_outside_the_tolerance_window_is_not_used(): void
    {
        // A rate from eight months ago is not evidence of today's rate. Using the nearest rate
        // regardless of age is how a report quietly prices this year's sales at last year's rate.
        $this->rate('SAR', 'KWD', '8.0000', CarbonImmutable::parse('2025-10-01'));

        $this->expectException(MissingExchangeRateException::class);

        $this->converter->convert(
            Money::of('800', 'SAR'),
            'KWD',
            CarbonImmutable::parse('2026-06-15'),
        );
    }

    #[Test]
    public function converting_to_the_same_currency_is_a_no_op_and_needs_no_rate(): void
    {
        $result = $this->converter->convert(
            Money::of('1234.567', 'KWD'),
            'KWD',
            CarbonImmutable::parse('2026-06-15'),
        );

        self::assertSame('1234.567', $result->toResponseString());
    }

    #[Test]
    public function zero_converts_without_a_rate_because_zero_is_zero_everywhere(): void
    {
        $result = $this->converter->convert(
            Money::zero('SAR'),
            'KWD',
            CarbonImmutable::parse('2026-06-15'),
        );

        self::assertSame('KWD', $result->currency);
        self::assertTrue($result->isZero());
    }

    #[Test]
    public function a_round_trip_through_the_company_currency_returns_the_original_amount(): void
    {
        // Both legs are quoted against the same base — the company's own currency — which is
        // how every real conversion runs, since a figure always belongs to a company.
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8.0000', $date);

        $toKwd = $this->converter->convert(Money::of('800', 'SAR'), 'KWD', $date, $this->companyId);
        $backToSar = $this->converter->convert($toKwd, 'SAR', $date, $this->companyId);

        self::assertSame('100.000', $toKwd->toResponseString());
        self::assertSame('800.00', $backToSar->toResponseString());
    }

    #[Test]
    public function without_a_company_the_base_is_the_target_currency(): void
    {
        // Documents the fallback: with no company to name a base, the target currency is used,
        // so only the one direction that has a stored rate can be converted. Converting the
        // other way then needs its own rate rather than silently inverting one.
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8.0000', $date);

        self::assertSame(
            '100.000',
            $this->converter->convert(Money::of('800', 'SAR'), 'KWD', $date)->toResponseString(),
        );

        $this->expectException(MissingExchangeRateException::class);
        CurrencyConverter::make()->convert(Money::of('100', 'KWD'), 'SAR', $date);
    }

    private function rate(string $currency, string $base, string $rate, CarbonImmutable $date): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'base_currency_code' => $base,
            'rate_date' => $date->toDateString(),
            'rate' => $rate,
            // bcmath is not installed on this platform, and the application avoids it for the
            // same reason: brick/math is the one decimal implementation in use.
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
            'source' => 'test',
        ]);
    }
}
