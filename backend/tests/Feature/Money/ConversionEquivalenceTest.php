<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConversionCorpus;
use Tests\TestCase;

/**
 * The authoritative engine, measured against the corpus.
 *
 * This suite exists before the optimisation it guards, which is the only order in which it
 * means anything. Its job is to turn "the fast path returns the same figures" from a claim
 * into a thing that fails a build. Once a SQL conversion path exists, it runs the same
 * `ConversionCorpus` and the two suites' expectations are literally the same constants.
 *
 * The figures here are hand-calculated from the rates in the corpus, not captured from this
 * converter. If the converter itself were wrong, this suite would say so rather than agree.
 */
final class ConversionEquivalenceTest extends TestCase
{
    use RefreshDatabase;

    private CurrencyConverter $converter;

    /** @var array{first: int, second: int} */
    private array $companies;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection, $first, $second] = $this->seedCompanies();
        $this->companies = ['first' => $first->id, 'second' => $second->id];

        ConversionCorpus::seed($connection->id, $this->companies);

        self::assertSame(
            ConversionCorpus::TOLERANCE_DAYS,
            (int) config('premier.fx_rate_tolerance_days', 31),
            'The corpus hand-calculates its tolerance boundary cases from a 31-day window. '
            .'If the configured window has changed, those two cases are measuring the wrong '
            .'boundary and must be recalculated rather than re-baselined.',
        );

        $this->converter = CurrencyConverter::make();
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[Test]
    #[DataProvider('conversionCases')]
    public function the_authoritative_converter_matches_the_corpus(string $name, array $case): void
    {
        $money = Money::of($case['amount'], $case['from']);
        $date = CarbonImmutable::parse($case['date']);
        $company = $case['company'] === null ? null : $this->companies[$case['company']];

        if ($case['expect'] === null) {
            // A fresh converter per refusal: an instance memoises a failed lookup, and a
            // shared instance would let one case's refusal stand in for the next one's.
            $this->expectException(MissingExchangeRateException::class);

            CurrencyConverter::make()->convert($money, $case['to'], $date, $company, $case['base']);

            return;
        }

        $result = $this->converter->convert($money, $case['to'], $date, $company, $case['base']);

        self::assertSame(
            $case['expect'],
            $result->toDecimalString(),
            "{$name}\n  condition: {$case['condition']}\n  {$case['why']}",
        );

        self::assertSame($case['to'], $result->currency, "{$name}: wrong currency on the result");

        if ($case['present'] !== null) {
            self::assertSame(
                $case['present'],
                $result->toResponseString(),
                "{$name}: presented at the wrong precision.\n  {$case['why']}",
            );
        }
    }

    /**
     * @param  array<string, mixed>  $case
     */
    #[Test]
    #[DataProvider('aggregateCases')]
    public function the_authoritative_converter_matches_the_corpus_when_amounts_are_added(string $name, array $case): void
    {
        $total = Money::zero($case['to']);

        foreach ($case['legs'] as $leg) {
            $total = $total->plus($this->converter->convert(
                Money::of($leg['amount'], $leg['from']),
                $case['to'],
                CarbonImmutable::parse($leg['date']),
                $leg['company'] === null ? null : $this->companies[$leg['company']],
            ));
        }

        self::assertSame(
            $case['expect'],
            $total->toDecimalString(),
            "{$name}\n  condition: {$case['condition']}\n  {$case['why']}",
        );
    }

    /**
     * The corpus must keep covering every condition the brief named. Without this, a case
     * can be deleted during an optimisation and the suite still passes, which is exactly how
     * an equivalence suite stops being evidence of anything.
     */
    #[Test]
    public function every_named_condition_has_at_least_one_case(): void
    {
        $required = [
            'same-currency conversion',
            'cross-currency conversion',
            'conversion direction',
            'company-specific rates',
            'historical document dates',
            'rate selection',
            'applicable fallback tolerance',
            'missing rates',
            'invalid rates',
            'credit notes',
            'negative values',
            'partial periods',
            'currency precision',
            'KWD three decimals',
            'rounding boundaries',
            'order versus invoice currency basis',
            'company currency versus transaction currency',
            'multi-company aggregation',
        ];

        $declared = array_merge(
            array_column(ConversionCorpus::cases(), 'condition'),
            array_column(ConversionCorpus::aggregateCases(), 'condition'),
        );

        $uncovered = [];

        foreach ($required as $condition) {
            $hit = false;

            foreach ($declared as $one) {
                if (str_contains($one, $condition)) {
                    $hit = true;

                    break;
                }
            }

            if (! $hit) {
                $uncovered[] = $condition;
            }
        }

        self::assertSame([], $uncovered, 'Conditions with no case in the corpus: '.implode(', ', $uncovered));
    }

    /**
     * Every case must state what it is for. A case with no stated condition is a case
     * nobody can tell is still measuring the right thing.
     */
    #[Test]
    public function every_case_declares_its_condition_and_its_working(): void
    {
        $thin = [];

        foreach (['cases', 'aggregateCases'] as $set) {
            /** @var array<string, array<string, mixed>> $cases */
            $cases = ConversionCorpus::{$set}();

            foreach ($cases as $name => $case) {
                if (($case['condition'] ?? '') === '' || strlen((string) ($case['why'] ?? '')) < 40) {
                    $thin[] = "{$set}: {$name}";
                }
            }
        }

        self::assertSame([], $thin, 'Cases with no condition or no working: '.implode('; ', $thin));
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>}> */
    public static function conversionCases(): iterable
    {
        foreach (ConversionCorpus::cases() as $name => $case) {
            yield $name => [$name, $case];
        }
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>}> */
    public static function aggregateCases(): iterable
    {
        foreach (ConversionCorpus::aggregateCases() as $name => $case) {
            // One cell, so the authoritative path adds before it converts. Only a suite that
            // can aggregate in the database can ask this; the fold suite does.
            if (($case['cell'] ?? null) === 'one') {
                continue;
            }

            yield $name => [$name, $case];
        }
    }
}
