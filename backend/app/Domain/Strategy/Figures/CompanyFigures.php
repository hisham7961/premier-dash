<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Figures;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\WhatWasRead;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcRanking;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\CompanyBooks;
use App\Domain\Strategy\Ports\OwnBooksFigures;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Strategy\Said;
use App\Domain\Support\KeptAnswer;
use App\Domain\Support\PeriodName;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use InvalidArgumentException;

/**
 * The figures of a company, for everything in the center. Nothing else here reads a book.
 *
 * It answers whoever is asking, whose permissions decide for the books of this company whatever else is in
 * view, or nobody in unattended work, and then `needs` says what a reader will have to hold. A figure that
 * nobody may see, nobody has read, or that begins before the books were read back to is told as not there.
 */
final readonly class CompanyFigures
{
    /**
     * Figures the registry of metrics does not have: the method that knows each, the permission it takes,
     * what it is read from, and whether it stands on one day, the last of those asked for.
     */
    private const OF_A_PERIOD = [
        'net_invoiced_sales' => ['netInvoicedSales', Permissions::FINANCE_VIEW, WhatWasRead::INVOICES, false],
        'credit_notes' => ['creditNotes', Permissions::FINANCE_VIEW, WhatWasRead::INVOICES, false],
        'net_profit' => ['netProfit', Permissions::FINANCE_VIEW_PROFIT, WhatWasRead::LEDGER, false],
        'unclassified_expenses' => ['unclassifiedExpenses', Permissions::FINANCE_VIEW_EXPENSES, WhatWasRead::LEDGER, false],
        'receivables' => ['receivablesAsOf', Permissions::FINANCE_VIEW_RECEIVABLES, WhatWasRead::LEDGER, true],
        'payables' => ['payablesAsOf', Permissions::FINANCE_VIEW_PAYABLES, WhatWasRead::LEDGER, true],
        'cash' => ['cashPosition', Permissions::FINANCE_VIEW_BANK_BALANCES, WhatWasRead::LEDGER, true],
    ];

    /** More would be asked of the books one after the other for a single line. */
    private const MOST_IN_A_SERIES = 120;

    public function __construct(
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private AuthorityInView $authority,
        private QueryEngine $engine,
        private AbcEngine $abc,
        private FinanceMetrics $finance,
        private BooksOfACompany $books,
        private OwnBooksFigures $ownBooks,
        private ReorderEngine $reorder,
        private SourcesStand $sources,
        private StateOfTheBooks $moved,
    ) {}

    /** @param  string  $id  of the registry of metrics, or of the figures of a period ({@see self::ids()}) */
    public function metric(LegalEntity $company, string $id, DateRange $days): Figure
    {
        $books = $this->books->of($company);
        $needs = $this->needsFor($books, $company, [$id], []);
        $withheld = $this->whyNot($company, $books, [$id], $needs);

        if ($withheld !== null) {
            return new Figure($id, $withheld, $days, $books->companyIds(), $needs);
        }

        if (self::isTold($id)) {
            return new Figure($id, $this->over($books->companyIds(), self::currencyOf($books), $days, fn (MetricContext $over): Metric => $this->engine->run($this->question(['metrics' => [$id]], $over), $over)->totals[$id], $company), $days, $books->companyIds(), $needs);
        }

        if ($books->keptHere) {
            return new Figure($id, $this->ownBooks->metric($company, $id, $days), $days, [], $needs);
        }

        $read = fn (MetricContext $over): Metric => $this->once($id, $over, fn (): array => [$this->read($id, $over)])[0];

        return new Figure(
            $id,
            $books->whyNotAdded === null
                ? $this->over($books->companyIds(), self::currencyOf($books), $days, $read)
                : self::notAdded($books),
            $days,
            $books->companyIds(),
            $needs,
            self::parts($books, fn (array $one): Metric => $this->over([$one['company_id']], $one['currency'], $days, $read)),
        );
    }

    /**
     * One question over the whole company. Where its books stand in two accounts there is no one answer, and
     * {@see self::askEach()} has one for each.
     *
     * @param  array{metrics: list<string>, dimensions?: list<string>, grain?: string, filters?: array<string, mixed>, sort?: string, limit?: int}  $query
     */
    public function ask(LegalEntity $company, array $query, DateRange $days): QueryResult
    {
        $books = $this->books->of($company);

        if (array_all($query['metrics'], self::isTold(...))) {
            $cut = [...$query['dimensions'] ?? [], ...array_keys($query['filters'] ?? [])];
            $why = $this->whyNot($company, $books, $query['metrics'], $this->needsFor($books, $company, $query['metrics'], $cut));

            return $why === null
                ? $this->over($books->companyIds(), self::currencyOf($books), $days, fn (MetricContext $over): QueryResult => $this->engine->run($this->question($query, $over), $over), $company)
                : self::noAnswer($query, $why);
        }

        $why = $this->whyNotAsked($company, $books, $query) ?? ($books->whyNotAdded === null ? null : self::notAdded($books));

        return $why === null
            ? $this->over($books->companyIds(), self::currencyOf($books), $days, fn (MetricContext $over): QueryResult => $this->engine->run($this->question($query, $over), $over))
            : self::noAnswer($query, $why);
    }

    /**
     * The same question of each company in Odoo by itself, in the currency of its books.
     *
     * @param  array{metrics: list<string>, dimensions?: list<string>, grain?: string, filters?: array<string, mixed>, sort?: string, limit?: int}  $query
     * @return list<array{company_id: int, name: string, currency: string, result: QueryResult}> none where it has no company there
     */
    public function askEach(LegalEntity $company, array $query, DateRange $days): array
    {
        $books = $this->books->of($company);
        $why = $this->whyNotAsked($company, $books, $query);

        return array_map(fn (array $one): array => [
            'company_id' => $one['company_id'], 'name' => $one['name'], 'currency' => $one['currency'],
            'result' => $why === null
                ? $this->over([$one['company_id']], $one['currency'], $days, fn (MetricContext $over): QueryResult => $this->engine->run($this->question($query, $over), $over))
                : self::noAnswer($query, $why),
        ], $books->inOdoo);
    }

    /**
     * The first of a list for each company in Odoo by itself, as it is shown and not to be reckoned with further,
     * and kept like a figure.
     *
     * @param  array{metrics: list<string>, dimensions: list<string>, sort: string, limit: int}  $query
     * @return list<array{name: string, currency: string, shown: array<string, mixed>}> `shown` as {@see QueryResult} is written out
     */
    public function shownOfEach(LegalEntity $company, array $query, DateRange $days): array
    {
        $books = $this->books->of($company);
        $why = $this->whyNotAsked($company, $books, $query);
        $plain = static fn (QueryResult $one): array => json_decode(json_encode($one, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true, 512, JSON_THROW_ON_ERROR);

        return array_map(fn (array $one): array => [
            'name' => $one['name'], 'currency' => $one['currency'],
            'shown' => $why !== null ? $plain(self::noAnswer($query, $why)) : $this->over([$one['company_id']], $one['currency'], $days, fn (MetricContext $over): array => $this->kept(
                json_encode($query, JSON_THROW_ON_ERROR), $over, fn (): array => $plain($this->engine->run($this->question($query, $over), $over)),
            )),
        ], $books->inOdoo);
    }

    /**
     * How much of the whole each one brings, in the classes of the ABC analysis, for each company in Odoo by
     * itself. Over everything there is and not over the first of it, with the shares the analysis suggests.
     *
     * @return array<int, AbcRanking> by the company; none where the reader may not see it or nothing can be ranked
     */
    public function classesOfEach(LegalEntity $company, string $metric, string $dimension, DateRange $days): array
    {
        $books = $this->books->of($company);
        $query = ['metrics' => [$metric], 'dimensions' => [$dimension]];

        if ($this->whyNotAsked($company, $books, $query) !== null) {
            return [];
        }

        $ranked = [];

        foreach ($books->inOdoo as $one) {
            $ranked[$one['company_id']] = $this->over([$one['company_id']], $one['currency'], $days, fn (MetricContext $over): AbcRanking => $this->abc->run($this->question($query, $over), $over, AbcThresholds::default())['ranking']);
        }

        return array_filter($ranked, static fn (AbcRanking $one): bool => $one->available);
    }

    /**
     * What the shelves hold of a few products and how long it lasts, for each company in Odoo by itself, as the
     * engine that plans what to buy says it. `why` instead where nothing of it may or can be read, and `counted` are
     * those whose stock Odoo keeps at all: of the others an empty shelf says nothing.
     *
     * @param  list<int>  $productIds
     * @return array{why: Metric|null, each: list<array{company_id: int, name: string, sources: array<string, SourceStanding>, products: array<int, ReorderRecommendation>}>}
     */
    public function shelvesOfEach(LegalEntity $company, array $productIds): array
    {
        $books = $this->books->of($company);
        $why = $this->whyNotAsked($company, $books, ['metrics' => ['stock_quantity'], 'dimensions' => ['product']])
            ?? ($books->inOdoo === [] ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : null);

        if ($why !== null) {
            return ['why' => $why, 'each' => []];
        }

        $today = CarbonImmutable::now(BusinessTime::zone());
        $theirs = ReorderEngine::productsOfEach($productIds, $books->companyIds());

        return ['why' => null, 'each' => array_map(fn (array $one): array => [
            'company_id' => $one['company_id'], 'name' => $one['name'],
            'sources' => $this->sources->of([FactSource::INVENTORY, FactSource::SALES_LINES, FactSource::PURCHASE_LINES], [$one['company_id']]),
            'products' => $theirs[$one['company_id']] === [] ? [] : $this->over([$one['company_id']], $one['currency'], DateRange::of($today, $today),
                fn (MetricContext $over): array => $this->reorder->recommend($theirs[$one['company_id']], $over)[$one['company_id']] ?? []),
        ], $books->inOdoo)];
    }

    /**
     * One figure after another in time, oldest first. A part of the first or last span is told as the days
     * it is.
     *
     * @param  string  $grain  `day, week, month, quarter, year`
     * @return list<Figure> none where the figure is known only as it stands now, or is not there at all
     */
    public function series(LegalEntity $company, string $id, string $grain, DateRange $days): array
    {
        $spans = self::spans($grain, $days);
        $books = $this->books->of($company);
        $needs = $this->needsFor($books, $company, [$id], []);

        if ($this->whyNot($company, $books, [$id], $needs) !== null || ((! $books->keptHere || self::isTold($id)) && self::isKnownOnlyNow($id, $grain))) {
            return [];
        }

        if (self::isTold($id)) {
            $line = $this->line($id, $grain, $spans, $books->companyIds(), self::currencyOf($books), $days, $company);

            return array_map(static fn (DateRange $span, int $at): Figure => new Figure($id, $line[$at], $span, $books->companyIds(), $needs), $spans, array_keys($spans));
        }

        if ($books->keptHere) {
            return array_map(fn (DateRange $span): Figure => new Figure($id, $this->ownBooks->metric($company, $id, $span), $span, [], $needs), $spans);
        }

        $total = $books->whyNotAdded === null
            ? $this->line($id, $grain, $spans, $books->companyIds(), self::currencyOf($books), $days)
            : array_fill(0, count($spans), self::notAdded($books));
        $each = self::parts($books, fn (array $one): array => $this->line($id, $grain, $spans, [$one['company_id']], $one['currency'], $days));

        return array_map(static fn (DateRange $span, int $at): Figure => new Figure(
            $id, $total[$at], $span, $books->companyIds(), $needs,
            array_map(static fn (array $one): array => [...$one, 'metric' => $one['metric'][$at]], $each),
        ), $spans, array_keys($spans));
    }

    /**
     * The permissions a reader of these figures has to hold, for a conclusion that rests on them.
     *
     * @param  list<string>  $ids
     * @param  list<string>  $dimensions
     * @return list<string>
     */
    public function needs(LegalEntity $company, array $ids, array $dimensions = []): array
    {
        return $this->needsFor($this->books->of($company), $company, $ids, $dimensions);
    }

    /** Whether a figure says how something stands on one day, the last of those asked about, and not what happened over them. */
    public static function standsOnOneDay(string $id): bool
    {
        return (self::OF_A_PERIOD[$id][3] ?? false) || self::isAsItStands($id);
    }

    /** The table a figure is made of, by the name its freshness is asked under, or null for one that is not known. */
    public static function restsOn(string $id): ?string
    {
        return match (self::OF_A_PERIOD[$id][2] ?? null) {
            WhatWasRead::INVOICES => FactSource::INVOICES,
            WhatWasRead::LEDGER => FactSource::RESULT_LINES,
            default => MetricRegistry::has($id) ? MetricRegistry::get($id)->source : null,
        };
    }

    /**
     * Those a page about this company offers: what a connected source tells is among them once one may be asked for it.
     *
     * @return list<string>
     */
    public function offered(LegalEntity $company): array
    {
        $books = $this->books->of($company);
        $today = BusinessTime::today();
        $told = $this->over($books->companyIds(), self::currencyOf($books), DateRange::of($today, $today), static fn (MetricContext $over): bool => $over->hasEntities(), $company);

        return $told ? self::ids() : array_values(array_filter(self::ids(), static fn (string $id): bool => ! self::isTold($id)));
    }

    /** @return list<string> every figure that can be asked for by its name */
    public static function ids(): array
    {
        return array_values(array_unique([...MetricRegistry::ids(), ...array_keys(self::OF_A_PERIOD)]));
    }

    /**
     * @param  list<string>  $ids
     * @param  list<string>  $dimensions
     * @return list<string>
     */
    private function needsFor(CompanyBooks $books, LegalEntity $company, array $ids, array $dimensions): array
    {
        $needs = [Permissions::STRATEGY_VIEW_FINANCE];

        foreach ($ids as $id) {
            $needs = [...$needs, ...match (true) {
                $books->keptHere && ! self::isTold($id) => $this->ownBooks->needs($id, $company),
                isset(self::OF_A_PERIOD[$id]) => Permissions::figuresNeed(self::OF_A_PERIOD[$id][1]),
                default => MetricRegistry::permissionsBehind([$id]),
            }];
        }

        return array_values(array_unique([...$needs, ...DimensionPermissions::behind($dimensions)]));
    }

    /**
     * Why nothing is read for whoever is asking, or null.
     *
     * @param  list<string>  $ids
     * @param  list<string>  $needs
     */
    private function whyNot(LegalEntity $company, CompanyBooks $books, array $ids, array $needs): ?Metric
    {
        $reader = $this->reader();

        if ($reader === null && ! $this->isForNobody($company)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        if ($reader !== null && CompaniesInReach::whyNot($reader, (int) $company->id) !== null) {
            return self::missing(Unavailable::NOT_PERMITTED, Said::of('strategy_core.closed.part_of_the_books'));
        }

        foreach ($needs as $permission) {
            if (! Needed::holds($reader, [$permission], (int) $company->id)) {
                return Metric::missing(Unavailable::NOT_PERMITTED, ...MissingPermission::said($permission, $reader));
            }
        }

        $strange = $books->keptHere ? [] : array_diff($ids, self::ids());

        return match (true) {
            $books->whyNotRead !== null && ! array_all($ids, self::isTold(...)) => self::missing(Unavailable::DATA_NOT_AVAILABLE, $books->whyNotRead),
            $strange !== [] => self::missing(Unavailable::DATA_NOT_AVAILABLE, Said::of('strategy_core.figures.no_such_figure')),
            default => null,
        };
    }

    /** @param  array{metrics: list<string>, dimensions?: list<string>, filters?: array<string, mixed>}  $query */
    private function whyNotAsked(LegalEntity $company, CompanyBooks $books, array $query): ?Metric
    {
        $cut = [...$query['dimensions'] ?? [], ...array_keys($query['filters'] ?? [])];

        return $this->whyNot($company, $books, $query['metrics'], $this->needsFor($books, $company, $query['metrics'], $cut))
            ?? ($books->keptHere ? self::missing(Unavailable::NOT_SAID_BY_OWN_ENTRIES, Said::of('strategy_core.figures.not_cut_by_own_books')) : null);
    }

    private function read(string $id, MetricContext $over): Metric
    {
        $begins = $this->readBackTo($id, $over);
        $day = $begins === null ? null : PeriodName::day($begins->toDateString(), 'en');
        $dayAr = $begins === null ? null : PeriodName::day($begins->toDateString(), 'ar');

        if (isset(self::OF_A_PERIOD[$id])) {
            [$method, , , $isABalance] = self::OF_A_PERIOD[$id];

            // What was open before the books begin is missing from a balance on any day.
            if ($isABalance && $begins !== null) {
                $figure = $this->finance->{$method}($over);

                return $figure->isAvailable() ? $figure->doubted(
                    (string) __('strategy_core.figures.balance_since', ['day' => $day], 'en'),
                    (string) __('strategy_core.figures.balance_since', ['day' => $dayAr], 'ar'),
                ) : $figure;
            }

            return $this->beginsTooLate($begins, $over) ?? $this->finance->{$method}($over);
        }

        if (self::isAsItStands($id) && $over->range->end->lessThan(CarbonImmutable::now(BusinessTime::zone())->startOfDay())) {
            return self::missing(Unavailable::DATA_NOT_AVAILABLE, Said::of('strategy_core.figures.only_now'));
        }

        return $this->beginsTooLate($begins, $over)
            ?? $this->engine->run($this->question(['metrics' => [$id]], $over), $over)->totals[$id];
    }

    /**
     * @param  list<DateRange>  $spans
     * @param  list<int>  $companyIds
     * @return list<Metric> one for each span
     */
    private function line(string $id, string $grain, array $spans, array $companyIds, string $currency, DateRange $days, ?LegalEntity $told = null): array
    {
        $read = function (MetricContext $over) use ($id, $grain, $spans): array {
            if (isset(self::OF_A_PERIOD[$id])) {
                return array_map(fn (DateRange $span): Metric => $this->read($id, $over->withRange($span)), $spans);
            }

            $found = [];

            foreach ($this->engine->run($this->question(['metrics' => [$id], 'grain' => $grain, 'limit' => AnalyticsQuery::MAX_LIMIT, 'totals' => false], $over), $over)->rows as $row) {
                $found[substr((string) $row->bucket, 0, 10)] = $row->metrics[$id];
            }

            $begins = $this->readBackTo($id, $over);

            // A span that was read in part holds less than happened, and nothing in its sum would say so.
            return array_map(fn (DateRange $span): Metric => $this->beginsTooLate($begins, $over->withRange($span))
                ?? $found[Grain::bucketStart($grain, $span->start)->toDateString()]
                ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), $spans);
        };

        // What sources tell changes without the books moving, so it is never one of the kept answers.
        return $this->over($companyIds, $currency, $days, fn (MetricContext $over): array => $told === null ? $this->once($id.' by '.$grain, $over, static fn (): array => $read($over)) : $read($over), $told);
    }

    /**
     * The same figure of the same days is asked by the tower, by each plan that aims at it and by the page of the
     * group, and a year of lines is added up for it. So it is kept, {@see self::kept()}.
     *
     * @param  Closure(): non-empty-list<Metric>  $read
     * @return non-empty-list<Metric>
     */
    private function once(string $what, MetricContext $over, Closure $read): array
    {
        return $over->user === null ? $read() : array_map(Metric::fromKept(...), $this->kept(
            $what, $over, static fn (): array => array_map(static fn (Metric $one): array => $one->toKept(), $read()),
        ));
    }

    /**
     * An answer in plain values, held for whoever has the same rights, under the state of the books: one record
     * read, one rate or one setting changed, and it is worked out again. What comes out is what would be worked out
     * anew. Whether the reader may have it was asked before.
     *
     * Unattended work is told what the books say as it asks.
     *
     * @param  Closure(): array<array-key, mixed>  $read
     * @return array<array-key, mixed>
     */
    private function kept(string $what, MetricContext $over, Closure $read): array
    {
        if ($over->user === null) {
            return $read();
        }

        $may = $over->user->authorityOnRecord();
        sort($may);
        $companies = $over->companyIds;
        sort($companies);
        $books = ReadOnce::of('the books behind figures of '.implode(',', $companies), fn (): string => $this->moved->stateOf($companies));

        return KeptAnswer::of(
            'figure-of-a-company',
            implode('|', [$what, $over->fingerprint(hash('sha256', implode(',', $may))), $books, BusinessTime::zone(), CarbonImmutable::now(BusinessTime::zone())->toDateString()]),
            $read,
        )[0];
    }

    /** The day a figure is known from, where the books have not been read back to their beginning. */
    private function readBackTo(string $id, MetricContext $over): ?CarbonImmutable
    {
        if (isset(self::OF_A_PERIOD[$id])) {
            return HistoricalCoverage::readBackTo([self::OF_A_PERIOD[$id][2]], $over->companyIds);
        }

        $sources = array_filter($this->question(['metrics' => [$id]], $over)->sources(), static fn (string $source): bool => ! FactSource::isSnapshot($source));

        return HistoricalCoverage::importedFrom(array_values($sources), $over);
    }

    private function beginsTooLate(?CarbonImmutable $begins, MetricContext $over): ?Metric
    {
        if ($begins === null || ! $over->range->start->lessThan($begins)) {
            return null;
        }

        $day = $begins->toDateString();

        return self::missing(
            Unavailable::BEFORE_COVERAGE,
            Said::of('strategy_core.figures.read_back_to', ['day' => ['en' => PeriodName::day($day, 'en'), 'ar' => PeriodName::day($day, 'ar')]]),
            ['held_from' => $day],
        );
    }

    /** @param  array<string, mixed>  $query */
    private function question(array $query, MetricContext $over): AnalyticsQuery
    {
        return $over->user === null ? AnalyticsQuery::forNobody($query, $over) : AnalyticsQuery::fromArray($query, $over->user, $over->range);
    }

    /**
     * Over exactly these companies, for whoever is asking, whatever else is in view. The scope of the
     * request is put back afterwards.
     *
     * @template T
     *
     * @param  list<int>  $companyIds
     * @param  Closure(MetricContext): T  $read
     * @param  ?LegalEntity  $told  for what its sources tell: the company it is about, which the books do not name
     * @return T
     */
    private function over(array $companyIds, string $currency, DateRange $days, Closure $read, ?LegalEntity $told = null): mixed
    {
        // No book at all is not none asked for, which would mean the usual ones.
        $companyIds = $companyIds === [] ? [-1] : $companyIds;
        $ask = function () use ($read, $days, $currency, $told): mixed {
            $over = MetricContext::from($this->companies, $days, $currency);

            return $read($told === null ? $over : $over->withEntities([(int) $told->id]));
        };
        $reader = $this->reader();

        return $reader === null
            ? $this->companies->runOver($companyIds, $ask)
            : $this->companies->preserving(function () use ($reader, $companyIds, $ask): mixed {
                $this->companies->resolve($reader, $companyIds);

                return $this->authority->about($companyIds, $ask);
            });
    }

    private function reader(): ?User
    {
        return $this->entities->user() ?? $this->companies->user();
    }

    /**
     * Unattended work holds itself to the company it is about. A request without a reader has done no such thing,
     * and work held to one company has done it for no other.
     */
    private function isForNobody(LegalEntity $company): bool
    {
        return $this->entities->ids() === [(int) $company->id];
    }

    /** Whether it is told by the sources the company connected. Then it is there also for a company that is not in Odoo. */
    private static function isTold(string $id): bool
    {
        return MetricRegistry::has($id) && FactSource::isTold(MetricRegistry::get($id)->source);
    }

    private static function isAsItStands(string $id): bool
    {
        return MetricRegistry::has($id) && FactSource::isSnapshot(MetricRegistry::get($id)->source);
    }

    private static function isKnownOnlyNow(string $id, string $grain): bool
    {
        return ! isset(self::OF_A_PERIOD[$id]) && AnalyticsQuery::refusesTimeGrain($id, $grain) !== null;
    }

    /** @return non-empty-list<DateRange> the days asked for, cut where one span ends and the next begins */
    private static function spans(string $grain, DateRange $days): array
    {
        if ($grain === Grain::HOUR || ! Grain::valid($grain) || Grain::buckets($grain, $days) > self::MOST_IN_A_SERIES) {
            throw new InvalidArgumentException("A series by '{$grain}' over {$days->days()} days is not told here.");
        }

        $spans = [];

        for ($from = $days->start; $from->lessThanOrEqualTo($days->end); $from = $to->addDay()) {
            $to = Grain::bucketEnd($grain, Grain::bucketStart($grain, $from)->toDateString())->startOfDay()->min($days->end);
            $spans[] = DateRange::of($from, $to);
        }

        return $spans;
    }

    /** Several companies are told apart also where they can be added. */
    private static function parts(CompanyBooks $books, Closure $metric): array
    {
        return count($books->inOdoo) < 2 ? [] : array_map(
            static fn (array $one): array => ['company_id' => $one['company_id'], 'name' => $one['name'], 'metric' => $metric($one)],
            $books->inOdoo,
        );
    }

    /** Where nobody settled one, a company with one set of books has the currency of those. */
    private static function currencyOf(CompanyBooks $books): string
    {
        return $books->currency ?? $books->inOdoo[0]['currency'] ?? (string) config('premier.default_reporting_currency', 'KWD');
    }

    private static function notAdded(CompanyBooks $books): Metric
    {
        $accounts = count(array_unique(array_column($books->inOdoo, 'connection_id')));

        return self::missing($accounts > 1 ? Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS : Unavailable::MISSING_EXCHANGE_RATE, $books->whyNotAdded);
    }

    /** @param  array{metrics: list<string>}  $query */
    private static function noAnswer(array $query, Metric $why): QueryResult
    {
        $metrics = array_values($query['metrics']);

        return new QueryResult([], array_fill_keys($metrics, $why), $metrics, 0);
    }

    /** @param  array<string, mixed>  $meta */
    private static function missing(string $reason, Said $why, array $meta = []): Metric
    {
        return Metric::missing($reason, $why->in('en'), $why->in('ar'), $meta);
    }
}
