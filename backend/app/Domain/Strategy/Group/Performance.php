<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Proportion;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\CompanyBooks;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How several companies did over the same days and how they may go on, side by side.
 *
 * Each stands in the currency of its own books and by itself. There is no total: what the companies come to
 * together is said by a finished report of the group ({@see ReportsOfTheGroup}) and by nothing else.
 */
final readonly class Performance
{
    /** The figures, and whether more of each is welcome. */
    public const FIGURES = ['ledger_revenue', 'net_profit', 'cash', 'receivables', 'payables'];

    /** What can be carried on into months to come: what happened in a month, and no balance. */
    public const AHEAD = ['ledger_revenue', 'net_profit'];

    /** Books all of these stand in. */
    private const READ_FROM = 'ledger_revenue';

    private const MONTHS_LOOKED_AT = 24;

    private const REGIONS = 8;

    public function __construct(
        private InTurn $inTurn, private CompanyFigures $figures, private BooksOfACompany $books, private SourcesStand $sources,
        private EntityClock $clock, private DatedNumbers $numbers,
    ) {}

    /**
     * Whether these days are over for every one of the companies, each by its own clock.
     *
     * @param  Collection<int, LegalEntity>  $companies
     */
    public function areOver(Collection $companies, string $lastDay): bool
    {
        return $companies->every(fn (LegalEntity $one): bool => $lastDay < $this->clock->today($one)->toDateString());
    }

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<array<string, mixed>>
     */
    public function over(Collection $companies, User $reader, DateRange $days): array
    {
        return $companies->map(fn (LegalEntity $company): array => [
            'company_id' => (int) $company->id,
            ...$this->inTurn->orElse($company, $reader, fn (): array => $this->figuresOf($company, $days), self::failed(...)),
        ])->values()->all();
    }

    /**
     * The next months of each, carried on from its own months before.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<array<string, mixed>>
     */
    public function ahead(Collection $companies, User $reader, string $figure, int $months): array
    {
        return $companies->map(fn (LegalEntity $company): array => [
            'company_id' => (int) $company->id,
            ...$this->inTurn->orElse($company, $reader, fn (): array => $this->aheadOf($company, $figure, $months), self::failed(...)),
        ])->values()->all();
    }

    /**
     * What each sold by the country of its customers, for each of its books.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<array<string, mixed>>
     */
    public function byRegion(Collection $companies, User $reader, DateRange $days): array
    {
        return $companies->map(fn (LegalEntity $company): array => [
            'company_id' => (int) $company->id,
            ...$this->inTurn->orElse($company, $reader, fn (): array => $this->regionsOf($company, $days), self::failed(...)),
        ])->values()->all();
    }

    /**
     * The last day that is over for every one of them.
     *
     * @param  Collection<int, LegalEntity>  $companies
     */
    public function lastDayOver(Collection $companies): string
    {
        return $companies->map(fn (LegalEntity $one): string => $this->clock->today($one)->subDay()->toDateString())->min();
    }

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<array<string, mixed>>
     */
    public function cashOn(Collection $companies, User $reader, DateRange $day): array
    {
        return $companies->map(fn (LegalEntity $company): array => [
            'company_id' => (int) $company->id,
            ...$this->inTurn->orElse($company, $reader, fn (): array => ['state' => 'told', 'figure' => $this->read($company, $this->books->of($company), 'cash', $day)], self::failed(...)),
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function figuresOf(LegalEntity $company, DateRange $days): array
    {
        $before = $days->previous();
        $books = $this->books->of($company);
        $rows = $now = [];

        foreach (self::FIGURES as $id) {
            $now[$id] = $this->read($company, $books, $id, $days);
            $was = $this->read($company, $books, $id, $before);
            $rows[$id] = ['figure' => $now[$id], 'before' => $was->metric, 'change' => Delta::between($now[$id]->metric, $was->metric, MetricRegistry::has($id) ? MetricRegistry::get($id) : null)];
        }

        return [
            'state' => 'told', 'days' => ['from' => $days->startDate(), 'to' => $days->endDate()], 'before' => ['from' => $before->startDate(), 'to' => $before->endDate()],
            'currency' => $books->currency, 'figures' => $rows,
            'net_margin' => Proportion::of($now['net_profit']->metric, $now['ledger_revenue']->metric),
        ];
    }

    private function read(LegalEntity $company, CompanyBooks $books, string $id, DateRange $days): Figure
    {
        $figure = $this->figures->metric($company, $id, $days);
        $until = $this->readUntil($company, $books);

        if ($until === null || $until >= $days->endDate()) {
            return $figure;
        }

        // Days nobody has read yet hold nothing, and nothing is not what happened on them.
        $missing = $until === '' ? Said::of('strategy_group.never_read') : Said::of('strategy_group.read_until', ['day' => $until]);
        $of = static fn (Metric $metric): Metric => $metric->isAvailable() ? Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $missing->in('en'), $missing->in('ar')) : $metric;

        return new Figure($figure->id, $of($figure->metric), $figure->days, $figure->companyIds, $figure->needs, array_map(
            static fn (array $part): array => [...$part, 'metric' => $of($part['metric'])], $figure->parts,
        ));
    }

    /** The last whole day of the company its books were read over: '' where they never were, null where nothing has to be read. */
    private function readUntil(LegalEntity $company, CompanyBooks $books): ?string
    {
        if ($books->keptHere || $books->whyNotRead !== null) {
            return null;
        }

        $source = MetricRegistry::get(self::READ_FROM)->source;
        $stands = $this->sources->of([$source], $books->companyIds())[$source] ?? null;

        return $stands?->lastRead === null || in_array($stands->state, [SourceStanding::NEVER, SourceStanding::ARRIVING], true)
            ? ''
            : $stands->lastRead->setTimezone($this->clock->zoneOf($company)['zone'])->subDay()->toDateString();
    }

    /** @return array<string, mixed> */
    private function aheadOf(LegalEntity $company, string $figure, int $months): array
    {
        $today = $this->clock->today($company);
        $books = $this->books->of($company);
        $until = $this->readUntil($company, $books);
        $lastDay = $until === null ? $today->subDay() : ($until === '' ? null : CarbonImmutable::parse(min($until, $today->subDay()->toDateString())));

        if ($lastDay === null) {
            return ['state' => 'not_known', 'said' => Said::of('strategy_group.never_read'), 'lines' => []];
        }

        // The last month every day of which was read.
        $end = $lastDay->addDay()->startOfMonth()->subDay();
        $series = $this->figures->series($company, $figure, Grain::MONTH, DateRange::of($end->startOfMonth()->subMonthsNoOverflow(self::MONTHS_LOOKED_AT - 1), $end));

        if ($series === []) {
            $why = $this->figures->metric($company, $figure, DateRange::of($end->startOfMonth(), $end))->metric;

            return ['state' => 'not_known', 'metric' => $why, 'lines' => []];
        }

        $lines = $series[0]->parts === []
            ? [['book' => null, 'metrics' => array_map(static fn (Figure $one): Metric => $one->metric, $series)]]
            : array_map(static fn (int $at): array => ['book' => $series[0]->parts[$at]['name'], 'metrics' => array_map(static fn (Figure $one): Metric => $one->parts[$at]['metric'], $series)], array_keys($series[0]->parts));

        return [
            'state' => 'told', 'until' => $end->toDateString(), 'why_not_added' => $books->whyNotAdded,
            'lines' => array_map(fn (array $line): array => ['book' => $line['book'], ...$this->carriedOn($line['metrics'], $series, $months, $today->toDateString(), $figure)], $lines),
        ];
    }

    /**
     * @param  list<Metric>  $metrics
     * @param  list<Figure>  $series
     * @return array<string, mixed>
     */
    private function carriedOn(array $metrics, array $series, int $months, string $today, string $figure): array
    {
        $known = array_filter($metrics, static fn (Metric $one): bool => $one->money() !== null);
        $currencies = array_unique(array_map(static fn (Metric $one): string => $one->money()->currency, $known));
        $doubted = array_values(array_filter($known, static fn (Metric $one): bool => $one->isEstimated()));

        if (count($currencies) !== 1) {
            return ['currency' => null, 'decimals' => null, 'metric' => $metrics[array_key_last($metrics)], 'outlook' => null, 'doubted' => null];
        }

        return [
            'currency' => array_values($currencies)[0], 'decimals' => CurrencyPrecision::for(array_values($currencies)[0]), 'metric' => null,
            'outlook' => $this->numbers->project(array_map(static fn (Metric $one, Figure $span): array => [
                'on' => $span->days->startDate(), 'value' => $one->money()?->toDecimalString(),
            ], $metrics, $series), Grain::MONTH, $months, $today, DatedNumbers::SUM, $figure !== 'net_profit'),
            // What is carried on from a doubted month is no surer than that month.
            'doubted' => $doubted === [] ? null : ['count' => count($doubted), 'basis' => $doubted[0]->basisIn('en'), 'basis_ar' => $doubted[0]->basisIn('ar')],
        ];
    }

    /** @return array<string, mixed> */
    private function regionsOf(LegalEntity $company, DateRange $days): array
    {
        $books = $this->books->of($company);
        $until = $this->readUntil($company, $books);

        if ($books->keptHere || $books->whyNotRead !== null || $books->inOdoo === []) {
            return ['state' => 'not_known', 'said' => $books->whyNotRead ?? Said::of('strategy_core.figures.not_cut_by_own_books'), 'books' => []];
        }

        if ($until !== null && $until < $days->endDate()) {
            return ['state' => 'not_known', 'said' => $until === '' ? Said::of('strategy_group.never_read') : Said::of('strategy_group.read_until', ['day' => $until]), 'books' => []];
        }

        return ['state' => 'told', 'books' => array_map(static fn (array $one): array => [
            'name' => $one['name'], 'currency' => $one['currency'], 'total' => $one['shown']['totals']['invoiced_revenue'] ?? null,
            'countries_in_all' => $one['shown']['total_groups'], 'rows' => $one['shown']['rows'],
        ], $this->figures->shownOfEach($company, ['metrics' => ['invoiced_revenue'], 'dimensions' => ['country'], 'sort' => 'invoiced_revenue', 'limit' => self::REGIONS], $days))];
    }

    /** @return array{state: string, said: Said} */
    private static function failed(): array
    {
        return ['state' => 'failed', 'said' => Said::of('strategy_group.did_not_answer')];
    }
}
