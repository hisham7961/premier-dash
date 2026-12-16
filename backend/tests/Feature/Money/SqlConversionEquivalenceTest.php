<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\RateCalendar;
use App\Models\Company;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConversionCorpus;
use Tests\TestCase;

/**
 * The database's arithmetic, against the same corpus as the converter's.
 *
 * `ConversionEquivalenceTest` runs these cases through `CurrencyConverter`. This runs the same
 * cases, with the same hand-calculated expectations, through `premier_convert_money` and the
 * rate calendar — the two pieces that let an aggregate convert without PHP. Sharing the corpus
 * rather than the code is the point: if both suites pass, the two engines agree on every one of
 * the seventeen conditions, and they agree with arithmetic worked out by hand rather than with
 * each other.
 *
 * The expression built here is the one `SqlMoneyFold` emits, short-circuits included, because a
 * conversion that is only right in the middle of its range is not right.
 *
 * One honest limit, stated rather than glossed: the division is carried to twelve decimals and
 * this suite cannot prove the rounding mode at that depth, because a difference in the twelfth
 * decimal survives into the sixth only if the product then lands within 1e-12 of a tie, and no
 * realistic rate and amount do that. The exact integer division is in the function for the
 * reason the migration gives, and what these cases prove is the rounding at the SIXTH decimal,
 * which is the one a figure is read at.
 */
final class SqlConversionEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{first: int, second: int} */
    private array $companies;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->companies = ['first' => $first->id, 'second' => $second->id];

        ConversionCorpus::seed($connection->id, $this->companies);
        RateCalendar::make()->rebuild();
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[Test]
    #[DataProvider('conversionCases')]
    public function the_database_matches_the_corpus(string $name, array $case): void
    {
        if ($case['engine'] === false) {
            self::markTestSkipped(
                'the aggregate cannot be asked this: it overrides the base currency, and a fact '
                .'row\'s base is its own company\'s. `no_application_code_overrides_the_base` '
                .'is what keeps that true.',
            );
        }

        $companyId = $case['company'] === null ? null : $this->companies[$case['company']];
        $base = $case['base'] ?? $this->baseFor($companyId, $case['to']);

        $from = $this->calendarRate($case['from'], $base, $case['date'], $companyId);
        $to = $this->calendarRate($case['to'], $base, $case['date'], $companyId);

        // The two short-circuits convert without consulting a rate at all, so the comparison for
        // those cases is that the figure comes out right WITHOUT one — which is the point of them.
        $shortCircuits = strtoupper($case['from']) === strtoupper($case['to'])
            || BigDecimal::of($case['amount'])->toScale(6, RoundingMode::HalfUp)->isZero();

        if ($case['expect'] !== null && $shortCircuits) {
            self::assertSame(
                $case['expect'],
                $this->convertInDatabase($case['amount'], $case['from'], $case['to'], $from ?? '1', $to ?? '1'),
                "{$name}\n  condition: {$case['condition']}\n  {$case['why']}",
            );

            return;
        }

        if ($case['expect'] === null) {
            // The converter refuses. The database must have no rate to offer either — which is
            // what makes a figure unavailable rather than short.
            self::assertTrue(
                $from === null || $to === null,
                "{$name}: the converter refuses this conversion and the calendar offers a rate for it.\n  {$case['why']}",
            );

            return;
        }

        self::assertNotNull($from, "{$name}: no calendar rate for {$case['from']} against {$base}");
        self::assertNotNull($to, "{$name}: no calendar rate for {$case['to']} against {$base}");

        self::assertSame(
            $case['expect'],
            $this->convertInDatabase($case['amount'], $case['from'], $case['to'], $from, $to),
            "{$name}\n  condition: {$case['condition']}\n  {$case['why']}",
        );
    }

    /**
     * Every rate the calendar holds is one the converter would have used. `RateCalendarTest`
     * proves that over the whole table; this is the same claim narrowed to the rates these
     * cases actually convert at, so a failure here names the case rather than a row.
     */
    #[Test]
    public function the_rates_these_cases_use_are_the_converter_s_own(): void
    {
        $converter = CurrencyConverter::make();
        $wrong = [];

        foreach (ConversionCorpus::cases() as $name => $case) {
            if ($case['engine'] === false) {
                continue;
            }

            $companyId = $case['company'] === null ? null : $this->companies[$case['company']];
            $base = $case['base'] ?? $this->baseFor($companyId, $case['to']);

            foreach ([$case['from'], $case['to']] as $currency) {
                $calendar = $this->calendarRate($currency, $base, $case['date'], $companyId);
                $live = $converter->rateOn($currency, $base, CarbonImmutable::parse($case['date']), $companyId);
                $expected = $live === null ? null : (string) $live->toScale(12);

                if ($calendar !== $expected) {
                    $wrong[] = "{$name} ({$currency}/{$base}): calendar ".($calendar ?? 'null').', converter '.($expected ?? 'null');
                }
            }
        }

        self::assertSame([], $wrong);
    }

    /**
     * Nothing in the application overrides the base currency.
     *
     * `convert()`'s fifth argument exists, and the aggregate cannot honour it: in SQL the base is
     * read from the company each fact row belongs to, which is what the converter itself falls
     * back to when the argument is absent. One corpus case passes it, and that case is skipped
     * above on the strength of this test. If a caller ever starts passing it, the skip becomes a
     * silent gap in the equivalence proof, so it fails here instead.
     */
    #[Test]
    public function no_application_code_overrides_the_base(): void
    {
        $offenders = [];

        foreach ($this->phpFilesUnder(app_path()) as $file) {
            $source = (string) file_get_contents($file);

            if (str_ends_with($file, 'CurrencyConverter.php')) {
                continue;
            }

            foreach ($this->argumentCounts($source, '->convert(') as $line => $count) {
                if ($count >= 5) {
                    $offenders[] = str_replace(app_path(), 'app', $file).':'.$line." passes {$count} arguments";
                }
            }

            if (preg_match('/baseCurrency\s*:/', $source) === 1) {
                $offenders[] = str_replace(app_path(), 'app', $file).' uses the baseCurrency named argument';
            }
        }

        self::assertSame([], $offenders,
            'something now overrides the conversion base, which the database path cannot reproduce');
    }

    /** @return list<string> */
    private function phpFilesUnder(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * How many arguments each call to $needle passes, by walking its own brackets rather than
     * counting commas in a regular expression, which a nested call breaks immediately.
     *
     * @return array<int, int> line number => argument count
     */
    private function argumentCounts(string $source, string $needle): array
    {
        $counts = [];
        $offset = 0;

        while (($at = strpos($source, $needle, $offset)) !== false) {
            $offset = $at + strlen($needle);
            $depth = 1;
            $arguments = 1;
            $empty = true;
            // PHP allows a trailing comma in an argument list, so the last separator does not
            // always introduce an argument. Whether anything followed it is the only way to tell.
            $sinceComma = false;

            for ($i = $offset, $length = strlen($source); $i < $length && $depth > 0; $i++) {
                $character = $source[$i];

                if ($character === '(' || $character === '[') {
                    $depth++;
                    $sinceComma = true;
                    $empty = false;
                } elseif ($character === ')' || $character === ']') {
                    $depth--;

                    if ($depth > 0) {
                        $sinceComma = true;
                        $empty = false;
                    }
                } elseif ($character === ',' && $depth === 1) {
                    $arguments++;
                    $sinceComma = false;
                } elseif (! ctype_space($character)) {
                    $sinceComma = true;
                    $empty = false;
                }
            }

            if (! $sinceComma && $arguments > 1) {
                $arguments--;
            }

            $counts[substr_count($source, "\n", 0, $at) + 1] = $empty ? 0 : $arguments;
        }

        return $counts;
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>}> */
    public static function conversionCases(): iterable
    {
        foreach (ConversionCorpus::cases() as $name => $case) {
            yield $name => [$name, $case];
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The SQL function against the library the converter divides with, on amounts and rates
     * nobody chose.
     *
     * The corpus cases are hand-calculated, which is what makes them readable and what limits
     * them: twenty-four points cannot show that an algebraic rearrangement of half-up rounding
     * holds everywhere. This runs the rearrangement against `Brick\Math` itself — the same
     * division at scale twelve, the same `RoundingMode::HalfUp`, the same final scale — over ten
     * thousand pseudo-random triples, including the rate magnitudes a real table holds (a dinar
     * against a riyal, a fils against a dollar) and amounts at both ends of a ledger.
     *
     * The seed is fixed, so a failure is reproducible and the suite does not change its mind
     * between runs.
     */
    #[Test]
    public function the_sql_function_agrees_with_brick_math_on_amounts_nobody_chose(): void
    {
        mt_srand(20261216);

        $disagreements = [];
        $checked = 0;

        for ($i = 0; $i < 10000; $i++) {
            $amount = BigDecimal::of((string) mt_rand(-2_000_000_000_000, 2_000_000_000_000))
                ->dividedBy('1000000', 6, RoundingMode::Unnecessary);

            // Rates as the table holds them: twelve decimals, from a fraction of a unit to a
            // few hundred units of the quoted currency per unit of the base.
            $rateFrom = BigDecimal::of((string) mt_rand(1, 500_000_000_000))
                ->dividedBy('1000000000', 12, RoundingMode::Unnecessary);
            $rateTo = BigDecimal::of((string) mt_rand(1, 500_000_000_000))
                ->dividedBy('1000000000', 12, RoundingMode::Unnecessary);

            $expected = (string) $amount
                ->dividedBy($rateFrom, 12, RoundingMode::HalfUp)
                ->multipliedBy($rateTo)
                ->toScale(6, RoundingMode::HalfUp);

            $actual = (string) BigDecimal::of((string) DB::selectOne(
                'select premier_convert_money(?::numeric, ?::numeric, ?::numeric) as converted',
                [(string) $amount, (string) $rateFrom, (string) $rateTo],
            )->converted)->toScale(6, RoundingMode::Unnecessary);

            $checked++;

            if ($actual !== $expected) {
                $disagreements[] = "{$amount} / {$rateFrom} * {$rateTo}: database {$actual}, Brick\\Math {$expected}";

                if (count($disagreements) >= 5) {
                    break;
                }
            }
        }

        self::assertSame(10000, $checked, 'the loop stopped early, so the claim is narrower than it reads');
        self::assertSame([], $disagreements, implode("\n", $disagreements));
    }

    /**
     * The expression `SqlMoneyFold` builds, run on one value.
     *
     * The two short-circuits are part of it: an amount already in the reporting currency is
     * passed through at scale six without a rate, and one that rounds to zero contributes zero
     * without a rate. Both are `convert()`'s own, and leaving either out of the SQL would turn
     * an untraded currency into an unavailable figure.
     */
    private function convertInDatabase(string $amount, string $from, string $to, string $rateFrom, string $rateTo): string
    {
        $value = DB::selectOne(
            'select case
                 when ? = ? then round(?::numeric, 6)
                 when round(?::numeric, 6) = 0 then 0
                 else premier_convert_money(?::numeric, ?::numeric, ?::numeric)
             end as converted',
            [strtoupper($from), strtoupper($to), $amount, $amount, $amount, $rateFrom, $rateTo],
        );

        // Postgres returns a numeric as a string whose scale follows the expression; the figure
        // is compared at Money::SCALE, which is where the application holds it.
        return (string) BigDecimal::of((string) $value->converted)
            ->toScale(6, RoundingMode::Unnecessary);
    }

    private function calendarRate(string $currency, string $base, string $date, ?int $companyId): ?string
    {
        $rate = DB::table(RateCalendar::TABLE)
            ->where('company_key', $companyId ?? RateCalendar::NO_COMPANY)
            ->where('base_currency_code', strtoupper($base))
            ->where('currency_code', strtoupper($currency))
            ->where('rate_date', $date)
            ->value('rate');

        return $rate === null ? null : (string) $rate;
    }

    /**
     * The base the converter would pick: the company's own functional currency, or the target
     * currency when there is no company to ask.
     */
    private function baseFor(?int $companyId, string $toCurrency): string
    {
        if ($companyId === null) {
            return strtoupper($toCurrency);
        }

        return strtoupper((string) Company::query()->withoutGlobalScopes()->whereKey($companyId)->value('currency_code'));
    }
}
