<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Consolidation\Working\Sections;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\ConsolidationRun;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One figure of several companies added: at one rate for each currency, the one that holds on the last day, out of the first
 * books there are. Each amount is converted as a whole. The rate is told beside it with the day it is of, and of a weak
 * currency as what one of the other is worth, since a tiny number tells nobody anything.
 * A company that tells nothing leaves a sum of the others that says so, and one without a rate is named and not guessed.
 * What the companies have with each other is taken from a report of the group over the same books and days; else it is
 * said to be in the sum still. What comes out is a sum of companies and no purse anybody could pay from.
 */
final readonly class GroupSum
{
    private const SECTIONS = ['ledger_revenue' => Sections::INCOME, 'operating_expenses' => Sections::EXPENSES];

    /** So many are converted at once to read the rate, which else would lose what stands behind the sixth decimal. */
    private const MANY = '1000000000';

    public function __construct(private CurrencyConverter $rates) {}

    /**
     * @param  array<int, Metric>  $by  what each company tells, in its own currency
     * @param  array<int, LegalEntity>  $companies
     * @return array{sum: Metric, rates: list<array{from: string, to: string, rate: string, on: string}>, silent: list<int>, without_rate: list<int>, between: Metric}
     */
    public function of(string $figure, array $by, array $companies, string $currency, string $from, string $until, bool $mayReadTheGroup): array
    {
        [$added, $rates, $silent, $without] = [[], [], [], []];
        $books = array_map(EntityBooks::verifiedCompanies(...), $companies);
        $table = array_find(array_merge(...array_values($books)), static fn (mixed $one): bool => $one !== null);

        foreach ($by as $company => $told) {
            $money = $told->money();

            if ($money === null) {
                $silent[] = $company;

                continue;
            }

            if ($money->currency === $currency) {
                $added[] = $told;

                continue;
            }

            try {
                $added[] = Metric::ok($this->rates->convert($money, $currency, CarbonImmutable::parse($until), $table))->asSureAs($told);
                // Nothing is nothing in every currency, and no rate is behind it.
                $money->isZero() || $rates[$money->currency] ??= $this->rate($money->currency, $currency, $until, $table);
            } catch (MissingExchangeRateException) {
                $without[] = $company;
            }
        }

        // A part that is not known is a part of the sum all the same: it is not told as if it were nought.
        $gaps = [...array_map(static fn (int $one): Metric => $by[$one], $silent), ...array_map(static fn (): Metric => Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE), $without)];

        return [
            'sum' => $added === [] ? ($gaps[0] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE)) : Pooled::sum([...$added, ...$gaps]), 'rates' => array_values($rates), 'silent' => $silent, 'without_rate' => $without,
            'between' => $mayReadTheGroup ? $this->between($figure, $books, $currency, $from, $until) : self::unknown(),
        ];
    }

    /** @return array{from: string, to: string, rate: string, on: string} to read and never to count with */
    private function rate(string $from, string $to, string $until, ?int $book): array
    {
        $day = CarbonImmutable::parse($until);
        $of = static fn (Money $many): BigDecimal => $many->amount->dividedBy(self::MANY, 18, RoundingMode::HalfUp);
        $rate = $of($this->rates->convert(Money::of(self::MANY, $from), $to, $day, $book));

        if ($rate->isLessThan('0.01')) {
            [$from, $to, $rate] = [$to, $from, $of($this->rates->convert(Money::of(self::MANY, $to), $from, $day, $book))];
        }

        return [
            'from' => $from, 'to' => $to, 'rate' => (string) $rate->toScale($rate->isLessThan(1) ? 6 : 4, RoundingMode::HalfUp)->strippedOfTrailingZeros(),
            'on' => $day->subDays($this->rates->conversionAgeDays($from, $to, $day, $book) ?? 0)->toDateString(),
        ];
    }

    /** @param  array<int, list<int>>  $books  by the company */
    private function between(string $figure, array $books, string $currency, string $from, string $until): Metric
    {
        $section = self::SECTIONS[$figure] ?? null;
        $all = array_values(array_unique(array_merge(...array_values($books))));

        if ($section === null || in_array([], $books, true) || $all === []) {
            return self::unknown();
        }

        sort($all);
        $run = ConsolidationRun::query()->withoutGlobalScopes()->where('state', ConsolidationRun::COMPLETED)->whereDate('period_from', $from)->whereDate('period_to', $until)->where('currency_code', $currency)
            ->whereRaw('(select array_agg(company_id order by company_id) from consolidation_run_companies where consolidation_run_id = consolidation_runs.id) = ?::bigint[]', ['{'.implode(',', $all).'}'])->orderByDesc('id')->value('id');
        $out = $run === null ? null : DB::table('consolidation_run_lines')->where('consolidation_run_id', $run)->where('section', $section)->sum('eliminations_amount');

        return $out === null ? self::unknown() : Metric::ok(Money::of((string) BigDecimal::of((string) $out)->abs(), $currency));
    }

    private static function unknown(): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'What these companies have with each other is still in this sum. No report of the group over the same books and days tells it.', 'ما بين هذه الشركات من تعاملات لا يزال داخل هذا المجموع. لا يوجد تقرير للمجموعة عن الدفاتر والأيام نفسها يبيّنه.');
    }
}
