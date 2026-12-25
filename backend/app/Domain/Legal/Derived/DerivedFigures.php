<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\BooksLack;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Profile\FiscalCalendar;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\TradeLines;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\MoneySum;
use App\Models\LegalEntity;
use ArrayObject;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a legal entity's books add up to over a window — the `derived` half of a rule's evidence.
 *
 * §10 asks this platform to monitor registration thresholds, and a threshold is a comparison
 * between a figure and a rule. The rules have existed since M2 and the figure did not: every
 * `derived` input answered `nothing_computed_it_yet`, so a VAT registration rule read `unknown`
 * however much the business sold. This computes them.
 *
 * ## Everything here is a sum of amounts Odoo posted
 *
 * Nothing is estimated, projected or apportioned. {@see DerivedFigure} says why the catalogue is
 * four figures and not more: a statutory threshold decided by a cost basis this platform
 * estimated, or by an extrapolation, is a figure nobody could defend in front of the authority
 * that asked for it.
 *
 * ## A window has to mean something on a date
 *
 * A threshold is tested *as at* a day — the day an obligation is evaluated, the day an owner
 * opens the screen. So each window is resolved against that date and the resolved window travels
 * with the figure, because "turnover" without one is not a figure. `fiscal_year` is resolved from
 * the entity's own recorded fiscal period and is **refused** where nobody recorded one, rather
 * than falling back to the calendar year: a business whose year ends in March, measured against a
 * calendar year, is measured against a window its own accounts do not have.
 *
 * ## Gaps are named, and a gap is not a nought
 *
 * No books at all, no single currency, a window this platform cannot place, a figure the
 * catalogue does not hold, a rule that does not say which figure it means — each is its own named
 * answer. None of them is nought, because nought is a claim: *this business sold nothing* is a
 * different statement from *nobody could work out what it sold*, and a threshold rule reading the
 * first answers **no** where the truth is unknown. §9 forbids exactly that conversion.
 *
 * ## Two kinds of books, and never both
 *
 * A company on Odoo is read from Odoo. One that is not is read from the entries somebody brought in
 * for it ({@see OwnBooks}), as far as an entry says anything: a month without one is unknown, so what
 * is certain comes back as this much or more.
 */
final class DerivedFigures
{
    private const NO_FISCAL_YEAR = 'no_fiscal_period_is_recorded_for_this_entity';

    /** The windows that are a part of the entity's own financial year. */
    private const OF_THE_FINANCIAL_YEAR = [
        'fiscal_year' => FiscalCalendar::YEAR, 'fiscal_half_year' => FiscalCalendar::HALF_YEAR, 'fiscal_quarter' => FiscalCalendar::QUARTER,
    ];

    /** Marks a figure that is missing because no document of its side of trade carries a tax. */
    private const UNTAXED = 'nothing_is_taxed';

    /** Kept, so that every figure about whom the entity sold to rests on one reading of the sales. */
    private ?Dealings $dealings = null;

    /** The part of what was sold or bought every figure asked for here is kept to, or null for all of it. */
    private ?PartOfTrade $only = null;

    /** @var ArrayObject<int, WindowOfBooks> what each entity's books lack, kept for as long as a rule is decided with one reading */
    private readonly ArrayObject $windows;

    /** @param  bool  $isForAReader  whether somebody is to be shown the figure, and so has to hold every book behind it */
    public function __construct(
        private readonly ?CurrencyConverter $converter = null,
        private readonly bool $isForAReader = true,
    ) {
        $this->windows = new ArrayObject;
    }

    /**
     * To decide what a rule says, where nobody is shown the figure.
     *
     * A rule's answer is about the entity, and it may not change with whoever caused it to be read.
     * What it read is masked in the trace it leaves behind.
     */
    public static function forARule(): self
    {
        return new self(isForAReader: false);
    }

    /** The same, asked about one part of what was sold or bought. */
    public function keptTo(?PartOfTrade $only): self
    {
        // The very same one where nothing changes, so that what it has read already is not read again.
        if ($only === $this->only) {
            return $this;
        }

        $kept = clone $this;
        $kept->only = $only;

        return $kept;
    }

    /**
     * One figure over one window, as at a date.
     *
     * A figure of {@see DealingFigure}, and one the books may hold less of than there was, comes with
     * `known` as well, which says how much of it is certain. Its `gap` then stands beside a figure and
     * not in place of one: it is why there may be more. `lacks` gives every such reason, with the day or
     * the number it names.
     *
     * @param  string|null  $country  the one asked about, where a figure is of one country
     * @param  string|null  $state  the same for a state, by its code on the register of places
     * @param  LimitCurrency|null  $in  the limit it is held against, where that is in another currency
     *                                  and its rule says at which rate the two are compared
     * @return array{
     *     metric: Metric,
     *     figure: ?string,
     *     window: ?string,
     *     from: ?string,
     *     to: ?string,
     *     currency: ?string,
     *     books_currency: ?string,
     *     companies_counted: int,
     *     companies_excluded_unverified: int,
     *     gap: ?string,
     *     known?: KnownAmount,
     *     lacks?: list<array{code: string, day: string|null, count: int|null, en: string, ar: string}>,
     * }
     */
    public function for(LegalEntity $entity, string $figure, string $window, CarbonImmutable $asOf, ?string $country = null, ?string $state = null, ?LimitCurrency $in = null): array
    {
        $answer = $this->over($entity, $figure, $window, $asOf, $country, $state, $in);

        return $in?->ofTheWhole($answer) ?? $answer;
    }

    /** @return array<string, mixed> as {@see self::for()} answers, before one day's rate has brought all of it in */
    private function over(LegalEntity $entity, string $figure, string $window, CarbonImmutable $asOf, ?string $country, ?string $state, ?LimitCurrency $in): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $ofTheBooks = EntityBooks::currencyFor($entity, $companies);
        $currency = $in?->isOfEachDay() ? $in->code : $ofTheBooks;
        $dealing = DealingFigure::catalogue()[$figure] ?? null;

        $answer = [
            'figure' => DerivedFigure::exists($figure) || $dealing !== null ? $figure : null,
            'window' => DerivedFigure::isWindow($window) ? $window : null,
            'from' => null,
            'to' => $asOf->toDateString(),
            'currency' => $currency,
            'books_currency' => $ofTheBooks,
            'companies_counted' => count($companies),
            'companies_excluded_unverified' => EntityBooks::proposedCompanyCount($entity),
        ];

        if ($answer['figure'] === null) {
            return $this->gap($answer, 'this_platform_does_not_compute_that_figure');
        }

        $isOfADay = DealingFigure::isOfADay($figure);

        if (! $isOfADay && ! DerivedFigure::isWindow($window)) {
            return $this->gap($answer, 'this_platform_cannot_place_that_window_on_a_date');
        }

        if ($dealing !== null) {
            $unasked = self::cannotBeAsked($entity, $figure, $country, $state);

            if ($unasked !== null) {
                return $this->gap($answer, $unasked);
            }
        }

        [$from, $windowGap] = $isOfADay ? [$asOf, null] : $this->windowStart($entity, $window, $asOf);

        if ($windowGap !== null) {
            return $this->gap($answer, $windowGap, $windowGap === self::NO_FISCAL_YEAR
                ? Unavailable::FINANCIAL_YEAR_NOT_RECORDED
                : Unavailable::DATA_NOT_AVAILABLE);
        }

        $answer['from'] = $from?->toDateString();

        $isOfTrade = $this->only !== null || DealingFigure::isOfTrade($figure);

        if ($companies === [] && $isOfTrade && OwnBooks::areKept($entity)) {
            return $this->gap($answer, 'an_entry_of_its_own_books_does_not_say_this', OwnBooks::doNotSay(Traded::unsaidByAnEntry($figure)));
        }

        if ($companies === []) {
            /** @var CarbonImmutable $from */
            $entries = OwnBooks::over($entity, $from->toDateString(), $asOf->toDateString(), $in);
            $answer['books_currency'] = OwnBooks::currencyOf($entity);

            return $entries !== null ? $this->outOfOwnEntries($answer, $figure, $dealing !== null, $entries) : $this->gap(
                $answer,
                'no_company_is_linked_to_this_entity_with_a_verified_link',
                EntityBooks::whyThereAreNone(),
            );
        }

        $withheld = $this->isForAReader ? EntityBooks::whyNotReadable($companies) : null;

        if ($withheld !== null) {
            return $this->gap(
                $answer,
                'not_every_company_of_this_entity_is_open_to_the_reader',
                (string) $withheld->reason,
                $withheld->detail,
                $withheld->detailAr,
            );
        }

        // A rule as well: what it is asked about is the whole entity, and nobody knows that sum.
        $apart = EntityBooks::whyKeptApart($companies);

        if ($apart !== null) {
            return $this->gap($answer, 'the_books_of_this_entity_are_in_several_odoo_accounts', $apart);
        }

        if ($currency === null && ! $isOfADay) {
            return $this->gap(
                $answer,
                'this_entity_states_no_currency_and_its_companies_do_not_agree',
                Unavailable::MISSING_EXCHANGE_RATE,
                'This entity states no functional currency and its companies do not agree on one, so these figures cannot be added together.',
                'لا يحدّد هذا الكيان عملة تشغيلية ولا تتفق شركاته على واحدة، فلا يمكن جمع هذه الأرقام.',
            );
        }

        /** @var CarbonImmutable $from */
        $unread = EntityBooks::whyNotReadBackTo(
            $companies,
            $this->tradesFrom($entity, $from)->toDateString(),
            DealingFigure::madeOf($figure),
        );

        if ($unread !== null) {
            return $this->gap($answer, 'part_of_the_window_has_not_been_read', (string) $unread->reason, $unread->detail, $unread->detailAr);
        }

        $lacks = $this->booksOf($entity)->ofFigure($figure, $from->toDateString(), $asOf->toDateString(), $this->only !== null);

        if ($isOfTrade) {
            return self::told($answer, $this->traded()->figure($figure, $entity, $companies, $from, $asOf, (string) $currency, $country, $state, $this->only, $in?->publishedEachDay()), $lacks);
        }

        if ($dealing !== null) {
            return self::told($answer, $this->dealings()->figure($figure, $entity, $companies, $from, $asOf, $currency, $country, $state, $in?->publishedEachDay()), $lacks);
        }

        $metric = $this->sum($figure, $companies, $from->toDateString(), $asOf->toDateString(), $currency, $in?->publishedEachDay());

        if ($metric->isAvailable() && $lacks !== []) {
            return self::told($answer, KnownAmount::exactly($metric), $lacks);
        }

        return $answer + ['metric' => $metric, 'gap' => match (true) {
            $metric->isAvailable() => null,
            self::isUntaxed($metric) => 'no_document_of_this_side_carries_a_tax',
            $metric->reason === Unavailable::TAX_LINES_NOT_MIRRORED => Traded::TAX_LINES_MISSING,
            default => 'the_figures_could_not_be_stated_in_one_currency',
        }];
    }

    /** What the books of an entity lack, read once for all the figures one rule after another asks for. */
    private function booksOf(LegalEntity $entity): WindowOfBooks
    {
        // What is shown to somebody is read again for each request, whoever keeps this object.
        return $this->isForAReader ? WindowOfBooks::of($entity) : $this->windows[(int) $entity->id] ??= WindowOfBooks::of($entity);
    }

    /**
     * A figure with what its days lack beside it.
     *
     * @param  array<string, mixed>  $answer
     * @param  list<BooksLack>  $lacks
     * @return array<string, mixed>
     */
    private static function told(array $answer, KnownAmount $known, array $lacks): array
    {
        if ($lacks === [] || ! $known->isKnown()) {
            return $answer + ['metric' => $known->amount, 'gap' => $known->because, 'known' => $known];
        }

        $all = WindowOfBooks::told($known, $lacks);

        return $answer + ['metric' => $all->amount, 'gap' => $all->because, 'known' => $all, 'lacks' => [
            ...WindowOfBooks::said($lacks),
            // What was not certain of it before, whatever else is missing.
            ...($known->isExact || $known->because === null ? [] : [['code' => $known->because, 'day' => null, 'count' => null] + array_combine(['en', 'ar'], array_map(
                static fn (string $in): string => (string) __('legal.rule_gap_'.$known->because, [], $in), ['en', 'ar'],
            ))]),
        ]];
    }

    /**
     * The figure out of the entries of a company that is not on Odoo.
     *
     * What they come to is certain and what a month without one would add is not, so where some months
     * are missing the figure is this much or more.
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function outOfOwnEntries(array $answer, string $figure, bool $isADealing, EntriesRead $entries): array
    {
        $answer['currency'] = $entries->currency;

        if ($figure !== DerivedFigure::TURNOVER) {
            return $this->gap($answer, 'an_entry_of_its_own_books_does_not_say_this', OwnBooks::doNotSay(match (true) {
                $isADealing => OwnBooks::DEALINGS,
                $figure === DerivedFigure::PURCHASES => OwnBooks::PURCHASES,
                default => OwnBooks::TAXABLE,
            }));
        }

        if (! $entries->saysAnything()) {
            return $this->gap($answer, 'some_months_have_no_entry_in_its_own_books', $entries->whyNotWhole());
        }

        $turnover = $entries->turnover();

        if (! $turnover->isAvailable()) {
            return $entries->currency === null
                ? $this->gap($answer, 'its_own_entries_are_in_several_currencies', $turnover)
                : $this->gap($answer, 'the_figures_could_not_be_stated_in_one_currency', $turnover);
        }

        if ($entries->isVerified()) {
            return $answer + ['metric' => $turnover, 'gap' => null];
        }

        // What is there is there, so a limit it passes is passed. That a limit is not reached takes more.
        $known = KnownAmount::orMore($turnover, $entries->hasSomethingInEveryMonth() ? 'its_own_books_are_not_known_to_be_complete' : 'some_months_have_no_entry_in_its_own_books');

        return $answer + ['metric' => $known->amount, 'gap' => $known->because, 'known' => $known];
    }

    /**
     * Whether a figure is missing because nothing on that side of trade carries a tax.
     *
     * Books like these say nothing about how much of the trade is taxable. Somebody who supposes
     * that all of it is has to say so, and asks this first.
     */
    public static function isUntaxed(Metric $figure): bool
    {
        return ($figure->meta[self::UNTAXED] ?? false) === true;
    }

    /** Whom the entity dealt with, read out of the books by whatever is bound to read them. */
    private function dealings(): Dealings
    {
        return $this->dealings ??= new Dealings(app(DealingsInTheBooks::class), $this->isForAReader ? app(CompanyContext::class)->user() : null, $this->isForAReader);
    }

    /** What it traded in, out of the same books. */
    private function traded(): Traded
    {
        return new Traded(app(TradeInTheBooks::class), $this->isForAReader ? app(CompanyContext::class)->user() : null, $this->isForAReader);
    }

    /** Why a figure about whom an entity dealt with cannot even be asked for, or null where it can. */
    private static function cannotBeAsked(LegalEntity $entity, string $figure, ?string $country, ?string $state): ?string
    {
        return match (true) {
            ! DealingFigure::isHeldAnywhere($figure) => 'the_statement_lines_do_not_say_where_a_transfer_came_from',
            DealingFigure::namesACountry($figure) && ($country === null || $country === '') => 'the_rule_does_not_say_which_country',
            DealingFigure::namesAState($figure) && ($state === null || $state === '') => 'the_rule_does_not_say_which_state',
            DealingFigure::namesAState($figure) && StateInTheBooks::of($state) === null => 'the_state_is_not_on_the_register_of_places',
            DealingFigure::isAbroad($figure) && trim((string) $entity->country_code) === '' => 'this_entity_records_no_country',
            default => null,
        };
    }

    /** The first day of a window on which there was a business to trade. */
    private function tradesFrom(LegalEntity $entity, CarbonImmutable $from): CarbonImmutable
    {
        $formed = $this->formationDate($entity);

        return $formed !== null && $formed->greaterThan($from) ? $formed : $from;
    }

    /**
     * How far back the mirror can answer for this entity's own companies — R10.13.
     *
     * The companies are the ones **verified against the entity** and not the ones a reader has
     * selected: asking about the wrong companies would hide months that are in fact imported or,
     * worse, let a projection be fitted to a month nobody has read.
     */
    public function importedFromFor(LegalEntity $entity): ?CarbonImmutable
    {
        return EntityBooks::readBackTo(EntityBooks::verifiedCompanies($entity));
    }

    /**
     * The figure month by month, as a series a forecaster can read — R10.13.
     *
     * Built from the same rows `self::sum()` reads, through the same `MoneySum`, converting each
     * row at its own date. That is the point of putting it here rather than writing a second
     * query: a forecast whose history is assembled differently from the figure printed beside it
     * is a forecast of a different quantity, and the difference would show up as a crossing date
     * that disagrees with the headroom on the same screen.
     *
     * ## A month with no rows is not always a nought
     *
     * The mirror holds rows where there was activity, so an empty month is ambiguous: it is
     * either a month the business did not trade, or a month nobody has imported yet. Filling both
     * with `0` and fitting a line through them is the specific failure
     * `HistoricalCoverage::importedFrom()` was written to stop in the analytics engine, and its
     * docblock puts it better than this one could — a projection fitted on fabricated noughts
     * "reads a year nobody has ever read as a year the business did not trade, and draws the
     * recovery as growth".
     *
     * So `$importedFrom` is a floor, and the caller supplies it. A month before it is left out of
     * the series and counted in `months_not_imported`; a month on or after it with no rows is a
     * real nought and stays one. The floor is not read here because it comes from a module this
     * one may not import, which is the same reason the projecting happens in the controller.
     *
     * @param  LimitCurrency|null  $in  the limit the months are drawn towards, as {@see self::for()} takes it
     * @return array{
     *     buckets: array<string, string>,
     *     currency: ?string,
     *     months_in_span: int,
     *     months_measured: int,
     *     months_not_imported: int,
     *     months_before_formation: int,
     *     months_with_no_rows: int,
     *     imported_from: ?string,
     *     formation_date: ?string,
     *     companies_counted: int,
     *     companies_excluded_unverified: int,
     *     unavailable_reason: ?string,
     *     because?: ?string,
     * }
     */
    public function seriesFor(
        LegalEntity $entity,
        string $figure,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?CarbonImmutable $importedFrom = null,
        ?string $country = null,
        ?string $state = null,
        ?LimitCurrency $in = null,
    ): array {
        $series = $this->monthByMonth($entity, $figure, $from, $to, $importedFrom, $country, $state, $in);

        return $in?->ofEveryMonth($series) ?? $series;
    }

    /** @return array<string, mixed> as {@see self::seriesFor()} answers, before one day's rate has brought all of it in */
    private function monthByMonth(
        LegalEntity $entity,
        string $figure,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?CarbonImmutable $importedFrom,
        ?string $country,
        ?string $state,
        ?LimitCurrency $in,
    ): array {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = $in?->isOfEachDay() ? $in->code : EntityBooks::currencyFor($entity, $companies);
        $formation = $this->formationDate($entity);

        // The same keys as an answer with a series, because the coverage is stated either way.
        $empty = [
            'buckets' => [],
            'currency' => $currency,
            'months_in_span' => 0,
            'months_measured' => 0,
            'months_not_imported' => 0,
            'months_before_formation' => 0,
            'months_with_no_rows' => 0,
            'imported_from' => $importedFrom?->toDateString(),
            'formation_date' => $formation?->toDateString(),
            'companies_counted' => count($companies),
            'companies_excluded_unverified' => EntityBooks::proposedCompanyCount($entity),
        ];

        $isOfSales = DealingFigure::isALimit($figure);

        if (! DerivedFigure::exists($figure) && (! $isOfSales || self::cannotBeAsked($entity, $figure, $country, $state) !== null)) {
            return $empty + ['unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE];
        }

        if ($companies === []) {
            return $this->seriesOfOwnEntries($entity, $figure, $from, $to, $empty, $in);
        }

        if ($this->isForAReader && EntityBooks::whyNotReadable($companies) !== null) {
            return $empty + ['unavailable_reason' => Unavailable::NOT_PERMITTED];
        }

        if (EntityBooks::whyKeptApart($companies) !== null) {
            return $empty + ['unavailable_reason' => Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS];
        }

        if ($currency === null) {
            return $empty + ['unavailable_reason' => Unavailable::MISSING_EXCHANGE_RATE];
        }

        // A month before the books begin is left out as one nobody read. One that is short in any other way
        // would bend the line, and whoever reads it is told why there is none.
        [$notYet, $short] = [[], null];

        foreach ($this->booksOf($entity)->ofFigure($figure, $from->startOfMonth()->toDateString(), $to->toDateString()) as $lack) {
            in_array($lack->code, WindowOfBooks::SETTLED_BY_A_WORD, true) ? $notYet[substr($lack->from, 0, 7)] = true : $short ??= $lack;
        }

        if ($short !== null) {
            return $empty + ['unavailable_reason' => (string) WindowOfBooks::why([$short])?->reason, 'because' => $short->code];
        }

        $declared = $isOfSales ? null : DerivedFigure::catalogue()[$figure];
        $byMonth = $isOfSales ? $this->dealings()->byMonth($figure, $entity, $companies, $from, $to, $currency, $country, $state, $in?->publishedEachDay()) : [];

        if ($byMonth instanceof Metric) {
            return $empty + ['unavailable_reason' => (string) $byMonth->reason];
        }

        if ($declared['from_tax_rows'] ?? false) {
            $incomplete = PostedTax::whyIncomplete($companies, $from->toDateString(), $to->toDateString(), $declared['customer']);

            // The documents missing their tax lines fall in some month, and that month would enter
            // the series as a dip the business never had.
            if ($incomplete !== null) {
                return $empty + ['unavailable_reason' => (string) $incomplete->reason];
            }
        }

        $rows = match (true) {
            $declared === null => collect(),
            $declared['from_tax_rows'] => PostedTax::rows($companies, $from->toDateString(), $to->toDateString(), $declared['customer']),
            default => self::lineRows($companies, $from->toDateString(), $to->toDateString(), $declared['customer']),
        };

        if (($declared['from_tax_rows'] ?? false) && $rows->isEmpty() && self::lineRows($companies, $from->toDateString(), $to->toDateString(), $declared['customer'])->isNotEmpty()) {
            return $empty + ['unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE];
        }

        /** @var array<string, MoneySum> $sums */
        $sums = [];

        foreach ($rows as $row) {
            $bucket = CarbonImmutable::parse((string) $row->date)->format('Y-m');

            $sums[$bucket] ??= new MoneySum($currency, $in?->publishedEachDay() ?? $this->converter ?? CurrencyConverter::make());
            $sums[$bucket]->add((string) $row->base, (string) $row->code, CarbonImmutable::parse((string) $row->date), (int) $row->company_id);
        }

        $buckets = [];
        $inSpan = 0;
        $notImported = 0;
        $beforeFormation = 0;
        $withNoRows = 0;
        $cursor = $from->startOfMonth();
        $last = $to->startOfMonth();

        /*
         * A month before the entity existed is not a month it traded nothing.
         *
         * Left in, it enters the series as a measured nought, and a trend fitted through a run of
         * them reads a company's incorporation as a recovery from a slump — the same error
         * `QueryEngine` documents for an unimported year, arriving from the other end. A young
         * business then gets a projection flattened by months in which it could not have sold
         * anything, which understates the figure a registration limit is compared against.
         *
         * Read through the entity scope, like every other fact: `windowStart()` already reads it
         * for `since_inception` and refuses when it is absent, so there is nothing new to trust
         * here. An entity with no recorded formation date is left exactly as it was — this floors
         * the span, it does not require the date.
         */
        while ($cursor->lessThanOrEqualTo($last)) {
            $bucket = $cursor->format('Y-m');
            $inSpan++;

            if ($formation !== null && $cursor->endOfMonth()->lessThan($formation)) {
                $beforeFormation++;
                $cursor = $cursor->addMonthNoOverflow();

                continue;
            }

            /*
             * The floor is compared against the FIRST day of the month, so a month the backfill
             * only partly reached is left out with the months before it.
             *
             * Comparing against the last day instead keeps that month — and keeps it summed from
             * whichever rows happen to have arrived, which is the thing to avoid: a backfill that
             * reached the 10th has imported a third of the month, and a third of a month sitting
             * in a series a trend is fitted to reads as a dip the business never had. Being one
             * month short of history is a smaller error than one fabricated dip in the middle of
             * it, and `months_not_imported` says which months went.
             */
            if (isset($notYet[$bucket]) || ($importedFrom !== null && $cursor->startOfMonth()->lessThan($importedFrom))) {
                $notImported++;
                $cursor = $cursor->addMonthNoOverflow();

                continue;
            }

            $sum = $sums[$bucket] ?? null;

            // What was sold somewhere has a month only where every sale in it can be placed. A line drawn
            // through the certain part of one would fall where somebody forgot to fill in an address.
            if (isset($byMonth[$bucket])) {
                if (! $byMonth[$bucket]->isExact || ! $byMonth[$bucket]->isKnown()) {
                    return ['months_in_span' => $inSpan, 'unavailable_reason' => Unavailable::DATA_NOT_AVAILABLE, 'because' => $byMonth[$bucket]->because] + $empty;
                }

                $buckets[$bucket] = (string) $byMonth[$bucket]->amount->decimal();
                $cursor = $cursor->addMonthNoOverflow();

                continue;
            }

            if ($sum === null) {
                /*
                 * Read as a nought, and counted.
                 *
                 * This class's own docblock says an empty month inside coverage is ambiguous: it
                 * is either a month the business did not trade or a month whose rows never
                 * arrived, and `sync_checkpoints` cannot tell them apart — it records that a
                 * backfill walked past a month, not that the month's rows landed, so a batch that
                 * failed mid-walk leaves exactly this hole and no checkpoint can see it. The
                 * classification guard can empty a month too, and that is "lines nobody has
                 * classified", not "no trade".
                 *
                 * Refusing on any empty month would refuse every business with a quiet season.
                 * Reading it as a nought and saying nothing would present the ambiguity as a
                 * measurement. So it is read as a nought and `months_with_no_rows` is published,
                 * which is the one thing a reader needs to judge a projection fitted to it.
                 */
                $withNoRows++;
                $buckets[$bucket] = '0';
                $cursor = $cursor->addMonthNoOverflow();

                continue;
            }

            if (! $sum->isComplete()) {
                return ['months_in_span' => $inSpan, 'unavailable_reason' => Unavailable::MISSING_EXCHANGE_RATE] + $empty;
            }

            $buckets[$bucket] = (string) $sum->total()->amount;
            $cursor = $cursor->addMonthNoOverflow();
        }

        return [
            'buckets' => $buckets,
            'currency' => $currency,
            'months_in_span' => $inSpan,
            'months_measured' => count($buckets),
            'months_not_imported' => $notImported,
            'months_before_formation' => $beforeFormation,
            'months_with_no_rows' => $withNoRows,
            'imported_from' => $importedFrom?->toDateString(),
            'formation_date' => $formation?->toDateString(),
            'companies_counted' => count($companies),
            'companies_excluded_unverified' => EntityBooks::proposedCompanyCount($entity),
            'unavailable_reason' => null,
        ];
    }

    /**
     * The same series out of a company's own entries: the last unbroken run of months somebody kept.
     *
     * An empty month here is never read as a nought, because nothing but a person can say that there
     * was nothing to book. Those before the run are counted with the months nobody read.
     *
     * @param  array<string, mixed>  $empty
     * @return array<string, mixed>
     */
    private function seriesOfOwnEntries(LegalEntity $entity, string $figure, CarbonImmutable $from, CarbonImmutable $to, array $empty, ?LimitCurrency $in): array
    {
        if (! OwnBooks::areKept($entity)) {
            return $empty + ['unavailable_reason' => Unavailable::NO_COMPANY_IN_SCOPE];
        }

        if ($figure !== DerivedFigure::TURNOVER) {
            return $empty + ['unavailable_reason' => Unavailable::NOT_SAID_BY_OWN_ENTRIES];
        }

        $run = OwnBooks::incomeByMonth($entity, $from->toDateString(), $to->toDateString(), $in);
        $span = (int) $from->startOfMonth()->diffInMonths($to->startOfMonth()) + 1;
        $measured = count($run['buckets']);

        return [
            ...$empty,
            'buckets' => $run['buckets'],
            'currency' => $run['currency'],
            'months_in_span' => $span,
            'months_measured' => $measured,
            'months_not_imported' => $run['months'] - $measured,
            'months_before_formation' => $span - $run['months'],
            'months_with_no_rows' => $run['quiet'],
            'imported_from' => $measured === 0 ? null : array_key_first($run['buckets']).'-01',
            'unavailable_reason' => match (true) {
                ! $run['complete'] => Unavailable::MISSING_EXCHANGE_RATE,
                $measured === 0 => Unavailable::MONTHS_WITHOUT_ENTRIES,
                default => null,
            },
        ];
    }

    /**
     * The figure day by day between two days, for whoever has to find the day something was passed.
     *
     * Refused for the same reasons as {@see self::for()}, except that books held from some day on answer
     * for the days after it.
     *
     * @param  LimitCurrency|null  $in  a limit in another currency into which each amount is brought at the rate
     *                                  of its own day. One rate for all of a period is not of these days
     * @return FigureByDay|string what was read, or why nothing can be told of any of these days
     */
    public function dayByDay(LegalEntity $entity, string $figure, CarbonImmutable $from, CarbonImmutable $to, ?string $country = null, ?string $state = null, ?LimitCurrency $in = null): FigureByDay|string
    {
        $isOfSales = DealingFigure::isALimit($figure);
        $companies = EntityBooks::verifiedCompanies($entity);
        $begins = $this->formationDate($entity)?->toDateString();
        [$first, $last] = [$from->toDateString(), $to->toDateString()];

        if (! $isOfSales && ! DerivedFigure::exists($figure)) {
            return 'this_platform_does_not_compute_that_figure';
        }

        if ($companies === []) {
            return match (true) {
                ! OwnBooks::areKept($entity) => 'no_company_is_linked_to_this_entity_with_a_verified_link',
                $figure !== DerivedFigure::TURNOVER => 'an_entry_of_its_own_books_does_not_say_this',
                default => self::ownEntriesByDay($entity, $from, $to, $begins, $in),
            };
        }

        $currency = $in?->isOfEachDay() ? $in->code : EntityBooks::currencyFor($entity, $companies);
        $refused = match (true) {
            $this->isForAReader && EntityBooks::whyNotReadable($companies) !== null => 'not_every_company_of_this_entity_is_open_to_the_reader',
            EntityBooks::whyKeptApart($companies) !== null => 'the_books_of_this_entity_are_in_several_odoo_accounts',
            $currency === null => 'this_entity_states_no_currency_and_its_companies_do_not_agree',
            EntityBooks::whyNotReadBackTo($companies, $last) !== null => FigureByDay::NOT_READ,
            default => $isOfSales ? self::cannotBeAsked($entity, $figure, $country, $state) : null,
        };

        if ($refused !== null) {
            return $refused;
        }

        $heldFrom = EntityBooks::readBackTo($companies)?->toDateString();
        $lacks = $this->booksOf($entity)->ofFigure($figure, $first, $last);
        $unit = DealingFigure::unitOf($figure, $currency);

        if ($isOfSales) {
            $byDay = $this->dealings()->byDay($figure, $entity, $companies, $from, $to, (string) $currency, $country, $state, $in?->publishedEachDay());

            if ($byDay instanceof Metric) {
                return $byDay->reason === Unavailable::NOT_PERMITTED ? Dealings::NOT_OPEN : FigureByDay::NO_RATE;
            }

            $told = new FigureByDay($from, $to, $unit, $begins, $heldFrom);

            foreach ($byDay as $day => $known) {
                $known->isKnown()
                    ? $told->say($day, BigDecimal::of((string) $known->amount->decimal()), BigDecimal::of((string) ($known->isExact ? $known->amount->decimal() : $known->most())), $known->because)
                    : $told->cannotSay($day);
            }

            return $told->lacking($lacks);
        }

        ['from_tax_rows' => $isTaxed, 'customer' => $ofSales] = DerivedFigure::catalogue()[$figure];
        $short = $isTaxed ? self::lastDayShortOfTaxLines($companies, $from, $to, $ofSales) : null;
        $told = new FigureByDay($from, $to, $unit, $begins, $short === null ? $heldFrom : max($heldFrom, $short->addDay()->toDateString()));
        $rows = $isTaxed ? PostedTax::rows($companies, $first, $last, $ofSales) : self::lineRows($companies, $first, $last, $ofSales);
        $converter = $in?->publishedEachDay() ?? $this->converter ?? CurrencyConverter::make();

        foreach ($rows->groupBy(static fn (\stdClass $row): string => substr((string) $row->date, 0, 10)) as $day => $ofTheDay) {
            $sum = new MoneySum((string) $currency, $converter);

            foreach ($ofTheDay as $row) {
                $sum->add((string) $row->base, (string) $row->code, CarbonImmutable::parse((string) $day), (int) $row->company_id);
            }

            $sum->isComplete() ? $told->say((string) $day, $sum->total()->amount, $sum->total()->amount) : $told->cannotSay((string) $day);
        }

        if ($isTaxed) {
            $days = static fn (Collection $of): array => $of->map(static fn (\stdClass $row): string => substr((string) $row->date, 0, 10))->unique()->values()->all();
            $told->countsWhatIsTaxed($days($rows), $days(self::lineRows($companies, $first, $last, $ofSales)));
        }

        return $told->lacking($lacks);
    }

    /**
     * Where the entity's customers were between two days, with how many sales there were into each country
     * and state.
     *
     * Books in two Odoo accounts are read one after the other: a place found in either is one it sells
     * into, and nothing is added. `rows` is null where nobody can say anything. Where the books have been
     * read over part of the days only or lack something else, what they show is certain, and `why` says that
     * there may be more.
     *
     * @return array{rows: list<array{country: string|null, state: string|null, invoices: int, ...}>|null, why: string|null}
     */
    public function soldByPlace(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $refused = match (true) {
            $companies === [] => OwnBooks::areKept($entity) ? 'an_entry_of_its_own_books_does_not_say_this' : 'no_company_is_linked_to_this_entity_with_a_verified_link',
            $this->isForAReader && EntityBooks::whyNotReadable($companies) !== null => 'not_every_company_of_this_entity_is_open_to_the_reader',
            EntityBooks::whyNotReadBackTo($companies, $to->toDateString()) !== null => FigureByDay::NOT_READ,
            default => null,
        };

        if ($refused !== null) {
            return ['rows' => null, 'why' => $refused];
        }

        $from = $this->tradesFrom($entity, $from);
        $heldFrom = EntityBooks::readBackTo($companies);
        $rows = [];

        foreach (EntityBooks::byAccount($companies) as $some) {
            // The sales are counted and no amount of them is kept, so any currency of these books will do.
            $currency = EntityBooks::currencyFor($entity, [$some[0]]);
            $sold = $currency === null ? null : $this->dealings()->places($some, $heldFrom?->max($from) ?? $from, $to, $currency);

            if (! is_array($sold)) {
                return ['rows' => null, 'why' => $sold?->reason === Unavailable::NOT_PERMITTED ? Dealings::NOT_OPEN : 'the_figure_could_not_be_computed'];
            }

            $rows = [...$rows, ...$sold];
        }

        return ['rows' => $rows, 'why' => $heldFrom?->greaterThan($from) === true
            ? FigureByDay::NOT_READ
            : ($this->booksOf($entity)->lacking($from->toDateString(), $to->toDateString())[0] ?? null)?->code];
    }

    private static function ownEntriesByDay(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to, ?string $begins, ?LimitCurrency $in): FigureByDay|string
    {
        $entries = OwnBooks::incomeByDay($entity, $from->toDateString(), $to->toDateString(), $in);

        if ($entries['currency'] === null) {
            return 'its_own_entries_are_in_several_currencies';
        }

        $told = new FigureByDay($from, $to, 'currency:'.$entries['currency'], $begins);

        foreach ($entries['income'] as $day => $income) {
            $income->isAvailable()
                ? $told->say((string) $day, BigDecimal::of((string) $income->decimal()), BigDecimal::of((string) $income->decimal()))
                : $told->cannotSay((string) $day);
        }

        $told->nobodySpokeOf($entries['without']);
        $told->mayHoldMore($entries['unverified']);

        return $told;
    }

    /**
     * The last day with a document that charged tax and none of whose tax lines is here, or null.
     *
     * What was taxed is known of the days after it. Found by asking about halves, which is a few counts and
     * only where there is such a document at all.
     *
     * @param  list<int>  $companies
     */
    private static function lastDayShortOfTaxLines(array $companies, CarbonImmutable $from, CarbonImmutable $to, bool $ofSales): ?CarbonImmutable
    {
        $isShort = static fn (CarbonImmutable $first, CarbonImmutable $last): bool => PostedTax::whyIncomplete($companies, $first->toDateString(), $last->toDateString(), $ofSales) !== null;

        if (! $isShort($from, $to)) {
            return null;
        }

        while ($from->lessThan($to)) {
            $middle = $from->addDays(intdiv((int) $from->diffInDays($to), 2));
            [$from, $to] = $isShort($middle->addDay(), $to) ? [$middle->addDay(), $to] : [$from, $middle];
        }

        return $to;
    }

    /**
     * Where the window begins that ends on each day of a span, the entity's own calendar read once.
     *
     * @return array<string, string|null> null for a day on which it cannot be placed
     */
    public function windowStartsBetween(LegalEntity $entity, string $window, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $grain = self::OF_THE_FINANCIAL_YEAR[$window] ?? null;
        $starts = [];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $starts[$day->toDateString()] = $grain === null ? $this->windowStartOn($entity, $window, $day)[0]?->toDateString() : null;
        }

        foreach ($grain === null ? [] : FiscalCalendar::of($entity)->between($from, $to, $grain) as $period) {
            for ($day = $period->from->max($from); $day->lessThanOrEqualTo($period->to) && $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
                $starts[$day->toDateString()] = $period->from->toDateString();
            }
        }

        return $starts;
    }

    /**
     * Where this window starts, if it were measured on some other date — R10.13.
     *
     * The same placement `self::for()` uses, reachable by a forecast that has to ask the question
     * once per future month. It exists so there is exactly one answer to *where does a rolling
     * year begin* in this module: a forecast that placed the window itself would, the first time
     * somebody edited one of the two, start crossing a limit in a window the position screen
     * beside it does not have.
     *
     * @return array{0: ?CarbonImmutable, 1: ?string} The first day, or why there is none.
     */
    public function windowStartOn(LegalEntity $entity, string $window, CarbonImmutable $on): array
    {
        if (! DerivedFigure::isWindow($window)) {
            return [null, 'this_platform_cannot_place_that_window_on_a_date'];
        }

        return $this->windowStart($entity, $window, $on);
    }

    /**
     * The entity's own recorded formation date, or null where nobody recorded one.
     *
     * The same column `windowStart()` reads for `since_inception`. There it refuses when absent,
     * because a window measured from inception needs an inception; here it only floors a span, so
     * an entity with no recorded date is left as it was rather than refused.
     */
    private function formationDate(LegalEntity $entity): ?CarbonImmutable
    {
        return $entity->formation_date === null
            ? null
            : CarbonImmutable::parse($entity->formation_date->toDateString());
    }

    /**
     * The first of the so many months that end on a date, both ends counted.
     *
     * A date that ends its month closes whole months, so six months to 30 June begin on 1 January
     * and a year to 29 February begins on 1 March. Any other date begins the day after its own
     * number in the month that many before.
     */
    private static function monthsEndingOn(CarbonImmutable $day, int $months): CarbonImmutable
    {
        return $day->isLastOfMonth()
            ? $day->startOfMonth()->subMonthsNoOverflow($months - 1)
            : $day->subMonthsNoOverflow($months)->addDay();
    }

    /**
     * The first day of the window, or why it has none.
     *
     * Every window ends on the date being asked about. `since_inception` and those of the financial
     * year need something recorded about the entity, and are refused by name rather than falling
     * back to a window somebody else's business has.
     *
     * @return array{0: ?CarbonImmutable, 1: ?string}
     */
    private function windowStart(LegalEntity $entity, string $window, CarbonImmutable $asOf): array
    {
        $months = RuleOutcome::rollingMonths($window);

        if ($months !== null) {
            return [self::monthsEndingOn($asOf, $months), null];
        }

        return match ($window) {
            'calendar_year' => [$asOf->startOfYear(), null],
            'quarter' => [$asOf->startOfQuarter(), null],
            'month' => [$asOf->startOfMonth(), null],
            'since_inception' => $entity->formation_date === null
                ? [null, 'no_formation_date_is_recorded_for_this_entity']
                : [CarbonImmutable::parse($entity->formation_date->toDateString()), null],
            default => isset(self::OF_THE_FINANCIAL_YEAR[$window])
                ? $this->financialPeriodStart($entity, $asOf, self::OF_THE_FINANCIAL_YEAR[$window])
                : [null, 'this_platform_cannot_place_that_window_on_a_date'],
        };
    }

    /**
     * The start of the financial year this date falls in, or of the part of it, from the entity's own
     * calendar.
     *
     * Refused where nobody recorded one: a business whose year ends in March, measured against a
     * calendar year, is measured against a window its own accounts do not have, and a threshold
     * crossed in the wrong window is an obligation asserted on the wrong day.
     *
     * @return array{0: ?CarbonImmutable, 1: ?string}
     */
    private function financialPeriodStart(LegalEntity $entity, CarbonImmutable $asOf, string $grain): array
    {
        $period = FiscalCalendar::of($entity)->periodOf($asOf, $grain);

        return $period === null ? [null, self::NO_FISCAL_YEAR] : [$period->from, null];
    }

    /**
     * The figure itself, summed into one currency.
     *
     * Two readings of each side of trade, and they read different tables. The untaxed value of
     * trade comes from the documents' own lines, narrowed to commercial ones as §13's P1
     * established — a cost-of-sale posting carries the product and quantity of the sale it costs,
     * and counting it would add the cost of goods to the turnover of selling them. The taxable
     * reading comes from {@see PostedTax}, which exists only where a tax applied.
     *
     * @param  list<int>  $companies
     */
    private function sum(string $figure, array $companies, string $from, string $to, string $currency, ?ExchangeRates $published = null): Metric
    {
        $declared = DerivedFigure::catalogue()[$figure];
        $incomplete = $declared['from_tax_rows'] ? PostedTax::whyIncomplete($companies, $from, $to, $declared['customer']) : null;

        if ($incomplete !== null) {
            return $incomplete;
        }

        $rows = $declared['from_tax_rows']
            ? PostedTax::rows($companies, $from, $to, $declared['customer'])
            : self::lineRows($companies, $from, $to, $declared['customer']);

        if ($declared['from_tax_rows'] && $rows->isEmpty() && self::lineRows($companies, $from, $to, $declared['customer'])->isNotEmpty()) {
            return self::untaxed($declared['customer']);
        }

        $sum = new MoneySum($currency, $published ?? $this->converter ?? CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add(
                (string) $row->base,
                (string) $row->code,
                CarbonImmutable::parse((string) $row->date),
                (int) $row->company_id,
            );
        }

        return Metric::summed($sum);
    }

    /**
     * Trade with no tax on any of it. A business that has not registered yet charges none, and a
     * nought here would tell exactly that business it is far below the limit.
     */
    private static function untaxed(bool $customer): Metric
    {
        return $customer
            ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, 'No sale in these books carries a tax, so how much of them is taxable is not known.', [self::UNTAXED => true], 'لا تحمل أي مبيعات في هذه الدفاتر ضريبة، فلا يُعرف كم منها خاضع للضريبة.')
            : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, 'No purchase in these books carries a tax, so how much of them is taxable is not known.', [self::UNTAXED => true], 'لا تحمل أي مشتريات في هذه الدفاتر ضريبة، فلا يُعرف كم منها خاضع للضريبة.');
    }

    /**
     * What was traded before tax, as rows of the shape {@see PostedTax::rows()} answers in.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass>
     */
    private static function lineRows(array $companies, string $from, string $to, bool $ofSales): Collection
    {
        return app(TradeLines::class)->of($ofSales, $companies, $from, $to);
    }

    /**
     * @param  array<string, mixed>  $answer
     * @param  Metric|string  $reason  the missing figure itself, where somebody else has already said it
     * @return array<string, mixed>
     */
    private function gap(
        array $answer,
        string $gap,
        Metric|string $reason = Unavailable::DATA_NOT_AVAILABLE,
        ?string $detail = null,
        ?string $detailAr = null,
    ): array {
        return $answer + [
            'metric' => $reason instanceof Metric ? $reason : Metric::unavailable($reason, $detail, [], $detailAr),
            'gap' => $gap,
        ];
    }
}
