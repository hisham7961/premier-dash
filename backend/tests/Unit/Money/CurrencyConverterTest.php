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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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
    public function a_stale_rate_is_disclosed(): void
    {
        // One published rate and nothing else. The figure converted on the rate's own day and
        // the figure converted on the last day of the tolerance window are the same number, the
        // same state and — until this was carried — the same payload: 100.000 KWD either way,
        // with nothing to say that the second was priced at a rate four weeks older than the
        // date the explanation names. The step function is right and is Odoo's own rule; what
        // was missing was any way for a reader reconciling against Odoo's rate table to tell the
        // two apart. The arithmetic is unchanged, and these two assertions say so first.
        $published = CarbonImmutable::parse('2026-06-01');
        $this->rate('SAR', 'KWD', '8.0000', $published);

        $sameDay = $this->converter->convert(Money::of('800', 'SAR'), 'KWD', $published);
        $lastDay = $this->converter->convert(Money::of('800', 'SAR'), 'KWD', $published->addDays(31));

        self::assertSame('100.000', $sameDay->toResponseString());
        self::assertSame('100.000', $lastDay->toResponseString());

        self::assertSame(0, $this->converter->rateAgeOn('SAR', 'KWD', $published));
        self::assertSame(31, $this->converter->rateAgeOn('SAR', 'KWD', $published->addDays(31)));
        // The same day, begun three hours earlier than in UTC or five hours later.
        self::assertSame(31, $this->converter->rateAgeOn('SAR', 'KWD', $published->addDays(31)->shiftTimezone('Asia/Kuwait')));
        self::assertSame(31, $this->converter->rateAgeOn('SAR', 'KWD', $published->addDays(31)->shiftTimezone('America/New_York')));
        self::assertSame(0, $this->converter->conversionAgeDays('SAR', 'KWD', $published, $this->companyId));
        self::assertSame(31, $this->converter->conversionAgeDays('SAR', 'KWD', $published->addDays(31), $this->companyId));

        // The day after the window closes the figure is withheld, so there is no age to report.
        self::assertNull($this->converter->rateAgeOn('SAR', 'KWD', $published->addDays(32)));
        self::assertNull($this->converter->conversionAgeDays('SAR', 'KWD', $published->addDays(32), $this->companyId));
    }

    #[Test]
    public function a_conversion_is_only_as_fresh_as_the_staler_of_its_two_legs(): void
    {
        // SAR -> AED for a company whose books are in dinars goes SAR -> KWD -> AED, so it uses
        // two published rates and is only as fresh as the older of them. Reporting the age of
        // whichever leg was looked up last would call a month-old figure current.
        $asked = CarbonImmutable::parse('2026-06-20');
        $this->rate('SAR', 'KWD', '8.0000', $asked);
        $this->rate('AED', 'KWD', '12.0000', $asked->subDays(20));

        self::assertSame(0, $this->converter->rateAgeOn('SAR', 'KWD', $asked));
        self::assertSame(20, $this->converter->rateAgeOn('AED', 'KWD', $asked));
        self::assertSame(20, $this->converter->conversionAgeDays('SAR', 'AED', $asked, $this->companyId));
    }

    #[Test]
    public function an_inverted_rate_is_no_fresher_than_the_row_it_was_read_from(): void
    {
        // The reciprocal arm reads the pair from the other end. Reading it backwards does not
        // republish it: the age is the stored row's own.
        $asked = CarbonImmutable::parse('2026-06-20');
        $this->rate('KWD', 'SAR', '0.1250', $asked->subDays(10));

        self::assertSame(10, $this->converter->rateAgeOn('SAR', 'KWD', $asked));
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
        // Documents the fallback: with no company to name a base, the target currency is used.
        //
        // The second half of this test used to assert that the other direction THREW, with the
        // comment "converting the other way then needs its own rate rather than silently
        // inverting one". That was a true description of the engine and a defence of a defect.
        // If eight riyals are one dinar then one hundred dinars are eight hundred riyals, and
        // there is nothing silent or uncertain about saying so: it is the same rate, read from
        // the other end. The engine was refusing a conversion it held the rate for, and the
        // configuration where that bit was a whole company's finance screen going blank —
        // a company keeps one base currency, so its rate rows all face one way, and a database
        // whose rows carry no company has rows facing only the lowest-numbered company's base.
        //
        // So the assertion is inverted, and this is a strengthening rather than a loosening: it
        // now pins the arithmetic of the inversion and the exactness of the round trip, where
        // before it pinned only that an answer was withheld. The refusals that are actually
        // refusals — no rate at all, a zero rate, a negative rate, a rate outside the tolerance
        // window — are unchanged and are asserted by their own cases in this file.
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8.0000', $date);

        self::assertSame(
            '100.000',
            $this->converter->convert(Money::of('800', 'SAR'), 'KWD', $date)->toResponseString(),
        );

        self::assertSame(
            '800.00',
            CurrencyConverter::make()->convert(Money::of('100', 'KWD'), 'SAR', $date)->toResponseString(),
        );
    }

    #[Test]
    public function a_pair_the_table_does_not_hold_in_either_direction_is_still_refused(): void
    {
        // The boundary of the case above. Reading a pair from either end is not the same thing as
        // inventing one: a currency the table says nothing about, in either direction, is still
        // unavailable rather than converted at parity.
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8.0000', $date);

        $this->expectException(MissingExchangeRateException::class);
        CurrencyConverter::make()->convert(Money::of('100', 'OMR'), 'KWD', $date);
    }

    #[Test]
    public function an_inverted_rate_is_never_preferred_over_a_stored_one(): void
    {
        // Both ends of the same pair are stored, and they disagree: 8.0000 one way and 0.2000
        // the other, which would be 5 inverted. The stored rate for the direction asked must win,
        // or every figure that resolved before this change would move.
        //
        // Not a contrived disagreement — it is what a real rate table looks like, where each
        // direction is published independently and rounded to its own precision.
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8.0000', $date);
        $this->rate('KWD', 'SAR', '0.2000', $date);

        // SAR -> KWD divides by the stored "SAR per KWD": 800 / 8 = 100, not 800 x 0.2 = 160.
        self::assertSame(
            '100.000',
            $this->converter->convert(Money::of('800', 'SAR'), 'KWD', $date, $this->companyId)->toResponseString(),
        );
    }

    #[Test]
    public function the_rate_table_is_read_once_per_series_not_once_per_date(): void
    {
        // A multi-currency aggregate converts each (currency, day) group at that day's rate,
        // so a year of daily groups used to issue a year of single-row queries: on a cold
        // dashboard, 440 of 489 queries were one rate each. Rates are a step function, so the
        // series can be read once and the step found in memory.
        $start = CarbonImmutable::parse('2026-01-01');

        for ($day = 0; $day < 90; $day++) {
            $this->rate('SAR', 'KWD', '8.'.str_pad((string) $day, 4, '0', STR_PAD_LEFT), $start->addDays($day));
        }

        $converter = CurrencyConverter::make();
        $queries = 0;

        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'currency_rates')) {
                $queries++;
            }
        });

        for ($day = 0; $day < 90; $day++) {
            $converter->convert(Money::of('100', 'SAR'), 'KWD', $start->addDays($day));
        }

        self::assertSame(1, $queries, 'Ninety dates must cost one query, not ninety.');
    }

    #[Test]
    public function a_rate_outside_the_tolerance_window_is_still_refused_when_the_series_is_read_whole(): void
    {
        // Reading the whole series must not quietly widen the window: the newest step before
        // the date is only usable if it is recent enough to still describe that date.
        $this->rate('SAR', 'KWD', '8.0000', CarbonImmutable::parse('2026-01-01'));

        $converter = CurrencyConverter::make();

        self::assertTrue($converter->canConvert('SAR', 'KWD', CarbonImmutable::parse('2026-01-20')));
        self::assertFalse($converter->canConvert('SAR', 'KWD', CarbonImmutable::parse('2026-06-01')));
    }

    #[Test]
    public function a_company_rate_still_wins_over_the_shared_one_when_both_series_exist(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('SAR', 'KWD', '8.0000', $date);
        $this->rate('SAR', 'KWD', '10.0000', $date, $this->companyId);

        $shared = CurrencyConverter::make()->convert(Money::of('80', 'SAR'), 'KWD', $date);
        $specific = CurrencyConverter::make()->convert(Money::of('80', 'SAR'), 'KWD', $date, $this->companyId);

        self::assertSame('10.000', $shared->toResponseString());
        self::assertSame('8.000', $specific->toResponseString());
    }

    #[Test]
    public function an_amount_times_the_rate_of_a_weak_currency_is_what_the_amount_converts_to(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');
        $this->rate('LBP', 'KWD', '291000', $date);
        $this->rate('SAR', 'KWD', '12.2', $date);
        $converter = CurrencyConverter::make();

        foreach ([['LBP', 'KWD'], ['KWD', 'LBP'], ['LBP', 'SAR'], ['SAR', 'LBP'], ['SAR', 'KWD'], ['KWD', 'KWD']] as [$from, $to]) {
            $whole = $converter->convert(Money::of('12345678.9', $from), $to, $date, $this->companyId);
            self::assertSame($whole->toResponseString(), Money::of($converter->rateBetween($from, $to, $date, $this->companyId)->multipliedBy('12345678.9'), $to)->toResponseString(), $from.' in '.$to);
        }

        $this->expectException(MissingExchangeRateException::class);
        $converter->rateBetween('EUR', 'KWD', $date);
    }

    #[Test]
    #[TestWith(['0.306748466257668712', '0.306748'])]
    #[TestWith(['3.75', '3.75'])]
    #[TestWith(['291000', '291000'])]
    #[TestWith(['0.012345678901', '0.0123457'])]
    #[TestWith(['0.000003436426116838', '0.00000343643'])]
    #[TestWith(['0', '0'])]
    public function a_rate_to_read_has_six_digits_that_say_something(string $rate, string $read): void
    {
        self::assertSame($read, CurrencyConverter::rateToRead($rate));
    }

    private function rate(string $currency, string $base, string $rate, CarbonImmutable $date, ?int $companyId = null): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'currency_code' => $currency,
            'company_id' => $companyId,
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
