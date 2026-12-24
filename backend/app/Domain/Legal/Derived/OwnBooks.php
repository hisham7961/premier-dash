<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Books\Completeness;
use App\Domain\Legal\Books\MonthStanding;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\MoneySum;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the entries of a company's own books come to.
 *
 * They are the books of a company that has none on Odoo. Once a company on Odoo is confirmed as its,
 * that one is read and these are left out: one company's books are kept in one place, and two
 * readings of one sale would be two sales.
 */
final class OwnBooks
{
    /** Which books an entity's figures come from. */
    public const ON_ODOO = 'odoo';

    public const OWN_ENTRIES = 'own_entries';

    public const NONE = 'none';

    /** What is known of a month: something was booked in it, nothing was, it is still running, or nothing. */
    public const BOOKED = 'booked';

    public const QUIET = 'quiet';

    public const RUNNING = 'running';

    public const UNKNOWN = 'unknown';

    /** Accounts offered for the next entry. One that is not among them is typed by its name. */
    private const MOST_ACCOUNTS = 300;

    /** What an entry has no place for, each with a sentence of its own. */
    public const TAXES = 'taxes';

    public const DEALINGS = 'dealings';

    public const PURCHASES = 'purchases';

    /** What was sold or bought: goods, a service, a subscription. */
    public const TRADED = 'traded';

    public const TAXABLE = 'taxable';

    public const JOURNALS = 'journals';

    /** What an expense was for: a cost of what was sold, or of running the company. */
    public const COSTS = 'costs';

    /** Which kind of asset, debt, income or expense an account is, beyond that it is one. */
    public const KINDS = 'kinds';

    /** Whether anything counts: an entry, or somebody's word that a month had none. */
    public static function areKept(LegalEntity $entity): bool
    {
        return app(LegalEntityContext::class)->once('whether '.$entity->id.' has books of its own', static fn (): bool => LegalAccountingImport::query()
            ->where('legal_entity_id', $entity->id)->counts()->exists());
    }

    /** Whether they are what every figure about this entity is read from. */
    public static function areRead(LegalEntity $entity): bool
    {
        return EntityBooks::verifiedCompanies($entity) === [] && self::areKept($entity);
    }

    /** The currency they are added up in: the entity's own, or the one they are all in. */
    public static function currencyOf(LegalEntity $entity): ?string
    {
        if (is_string($entity->functional_currency) && $entity->functional_currency !== '') {
            return strtoupper($entity->functional_currency);
        }

        $found = app(LegalEntityContext::class)->once('currencies of the own books of '.$entity->id,
            static fn (): Collection => self::counted($entity)->distinct()->limit(2)->pluck('currency'));

        return $found->count() === 1 ? strtoupper((string) $found->first()) : null;
    }

    /**
     * What they say of the days between two, or null where nobody ever brought any in.
     *
     * @param  LimitCurrency|null  $in  a limit whose currency each amount is brought into at the rate of its own day
     */
    public static function over(LegalEntity $entity, string $from, string $to, ?LimitCurrency $in = null): ?EntriesRead
    {
        if (! self::areKept($entity)) {
            return null;
        }

        [$currency, $rates] = self::addedIn($entity, $in);
        $rows = self::dayByDay($entity, $from, $to);
        [$months, $without, $quiet] = self::monthsOf($entity, $from, $to);
        $days = $rows->pluck('entry_date');

        return new EntriesRead(
            from: $from,
            to: $to,
            currency: $currency,
            income: self::added($rows, 'income', $currency, $rates),
            expenses: self::added($rows, 'expenses', $currency, $rates),
            lines: (int) $rows->sum('lines'),
            firstOn: $days->isEmpty() ? null : (string) $days->min(),
            lastOn: $days->isEmpty() ? null : (string) $days->max(),
            months: count($months),
            without: $without,
            quiet: $quiet,
            standings: Completeness::of($entity, $from, $to, [$months, $without, $quiet]),
        );
    }

    /**
     * Their income month by month, up to the last day asked about.
     *
     * Only the last unbroken run of months: what came before a month nobody said anything about cannot
     * be read on from.
     *
     * @param  LimitCurrency|null  $in  as {@see self::over()} takes it
     * @return array{buckets: array<string, string>, currency: ?string, months: int, quiet: int, complete: bool}
     */
    public static function incomeByMonth(LegalEntity $entity, string $from, string $to, ?LimitCurrency $in = null): array
    {
        [$currency, $rates] = self::addedIn($entity, $in);
        [$months, $without, $quiet] = self::monthsOf($entity, $from, $to);
        $run = [];

        foreach (array_reverse($months) as $month) {
            if (in_array($month, $without, true)) {
                break;
            }

            array_unshift($run, $month);
        }

        $byMonth = $run === [] ? collect() : self::dayByDay($entity, max($from, $run[0].'-01'), $to)
            ->groupBy(static fn (object $row): string => substr((string) $row->entry_date, 0, 7));
        $buckets = [];

        foreach ($run as $month) {
            $money = self::added($byMonth->get($month, collect()), 'income', $currency, $rates)->money();

            if ($money === null) {
                return ['buckets' => [], 'currency' => $currency, 'months' => count($months), 'quiet' => 0, 'complete' => false];
            }

            $buckets[$month] = (string) $money->amount;
        }

        return [
            'buckets' => $buckets, 'currency' => $currency, 'months' => count($months),
            'quiet' => count(array_intersect($run, $quiet)), 'complete' => true,
        ];
    }

    /**
     * The same day by day, the months nobody said anything about, and those nothing says are complete.
     *
     * @param  LimitCurrency|null  $in  as {@see self::over()} takes it
     * @return array{currency: ?string, income: array<string, Metric>, without: list<string>, unverified: list<string>}
     */
    public static function incomeByDay(LegalEntity $entity, string $from, string $to, ?LimitCurrency $in = null): array
    {
        [$currency, $rates] = self::addedIn($entity, $in);
        $known = self::monthsOf($entity, $from, $to);

        return [
            'currency' => $currency,
            'income' => self::dayByDay($entity, $from, $to)
                ->groupBy(static fn (object $row): string => substr((string) $row->entry_date, 0, 10))
                ->map(static fn (Collection $rows): Metric => self::added($rows, 'income', $currency, $rates))->all(),
            'without' => $known[1],
            'unverified' => array_values(array_diff(array_column(array_filter(
                Completeness::of($entity, $from, $to, $known),
                static fn (MonthStanding $month): bool => MonthStanding::rank($month->state) < MonthStanding::rank(MonthStanding::RECONCILED),
            ), 'month'), $known[1])),
        ];
    }

    /**
     * One year of them as a person reads it: every month there was a company, the latest first, with
     * what came in, what went out, and whether anybody said anything of it at all.
     *
     * @return list<array{month: string, state: string, income: ?Metric, expenses: ?Metric, lines: int}>
     */
    public static function year(LegalEntity $entity, int $year, CarbonImmutable $today): array
    {
        $currency = self::currencyOf($entity);
        $from = $year.'-01-01';
        $to = min($year.'-12-31', $today->toDateString());

        // A company nobody has formed has no month to answer for, until something is booked for it.
        if ($from > $to || ($entity->isPlanned() && ! self::areKept($entity))) {
            return [];
        }

        [$months, , $quiet] = self::monthsOf($entity, $from, $to);
        $booked = self::dayByDay($entity, $from, $to)->groupBy(static fn (object $row): string => substr((string) $row->entry_date, 0, 7));
        // What was booked before the day it was formed is shown too: it is there, and it counts.
        $all = collect($months)->merge($booked->keys())->unique()->sortDesc()->values();

        return $all->map(static function (string $month) use ($booked, $quiet, $currency, $today): array {
            $rows = $booked->get($month);

            return [
                'month' => $month,
                'state' => match (true) {
                    $rows !== null => self::BOOKED,
                    in_array($month, $quiet, true) => self::QUIET,
                    $month === $today->format('Y-m') => self::RUNNING,
                    default => self::UNKNOWN,
                },
                'income' => $rows === null ? null : self::added($rows, 'income', $currency),
                'expenses' => $rows === null ? null : self::added($rows, 'expenses', $currency),
                'lines' => (int) ($rows?->sum('lines') ?? 0),
            ];
        })->all();
    }

    /**
     * The years a person can look at: from the first anything is known of to this one.
     *
     * @return list<int>
     */
    public static function years(LegalEntity $entity, CarbonImmutable $today): array
    {
        $first = self::counted($entity)->min('entry_date');
        $starts = array_filter([$first === null ? null : (int) substr((string) $first, 0, 4), $entity->formation_date?->year]);

        return array_reverse(range(min([...$starts, (int) $today->year]), (int) $today->year));
    }

    /**
     * The accounts anything was booked to, so that the next entry names one of them again, and how many
     * there are where the list ends before they do.
     *
     * @return array{0: list<array{code: ?string, name: ?string, type: string}>, 1: int}
     */
    public static function accounts(LegalEntity $entity): array
    {
        $all = self::counted($entity)
            ->groupBy('account_code', 'account_name', 'account_type')
            ->toBase()->select(['account_code as code', 'account_name as name', 'account_type as type']);

        return [
            (clone $all)->orderBy('account_type')->orderBy('account_code')->orderBy('account_name')->limit(self::MOST_ACCOUNTS)->get()
                ->map(static fn (object $row): array => ['code' => $row->code, 'name' => $row->name, 'type' => (string) $row->type])->all(),
            $all->getCountForPagination(),
        ];
    }

    /**
     * What each account came to in each month up to a day: what it was debited less what it was credited.
     *
     * @return Collection<string, Collection<int, object>> by month
     */
    public static function moved(int $entityId, string $last): Collection
    {
        return LegalAccountingEntry::query()->accepted()->where('legal_accounting_entries.legal_entity_id', $entityId)->whereDate('entry_date', '<=', $last)
            ->toBase()->selectRaw("to_char(entry_date, 'YYYY-MM') as month, account_code, case when account_code is null then lower(account_name) else '' end as account_name, currency, sum(debit - credit)::text as moved")
            ->groupByRaw('1, 2, 3, 4')->get()->groupBy('month');
    }

    /** The first day anything was booked on, or null where nothing ever was. */
    public static function firstDay(LegalEntity $entity): ?string
    {
        $first = self::counted($entity)->min('entry_date');

        return $first === null ? null : substr((string) $first, 0, 10);
    }

    /**
     * The lines a figure over these days rests on, by number.
     *
     * @return list<int>
     */
    public static function linesBetween(LegalEntity $entity, string $from, string $to): array
    {
        return self::counted($entity)->whereBetween('entry_date', [$from, $to])->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    /** Whether everything booked up to a day is in this one currency. What an account holds has no rate of one day. */
    public static function areAllIn(LegalEntity $entity, string $currency, string $to): bool
    {
        return ! self::counted($entity)->where('entry_date', '<=', $to)->where('currency', '<>', $currency)->exists();
    }

    /**
     * Every account of them: where it stood before a span, what went through it, and where that left it.
     * Debit less credit, in the currency they are booked in.
     *
     * @return list<array{account: string, code: ?string, name: string, type: string, opening: BigDecimal, debit: BigDecimal, credit: BigDecimal, closing: BigDecimal, lines: int}>
     */
    public static function balances(LegalEntity $entity, string $from, string $to): array
    {
        return self::counted($entity)
            ->where('entry_date', '<=', $to)
            ->groupByRaw('account_code, case when account_code is null then lower(account_name) end, account_type')
            ->orderBy('account_type')->orderBy('account_code')->orderByRaw('max(account_name)')
            ->toBase()
            ->selectRaw('account_code as code, max(account_name) as name, account_type as type,
                COUNT(*) FILTER (WHERE entry_date >= ?) as lines,
                COALESCE(SUM(debit - credit) FILTER (WHERE entry_date < ?), 0)::text as opening,
                COALESCE(SUM(debit) FILTER (WHERE entry_date >= ?), 0)::text as debit,
                COALESCE(SUM(credit) FILTER (WHERE entry_date >= ?), 0)::text as credit,
                SUM(debit - credit)::text as closing', [$from, $from, $from, $from])
            ->get()
            ->map(static fn (object $row): array => [
                'account' => ($row->code ?? mb_strtolower((string) $row->name)).'|'.$row->type,
                'code' => $row->code,
                'name' => (string) ($row->name ?? $row->code),
                'type' => (string) $row->type,
                'opening' => BigDecimal::of((string) $row->opening),
                'debit' => BigDecimal::of((string) $row->debit),
                'credit' => BigDecimal::of((string) $row->credit),
                'closing' => BigDecimal::of((string) $row->closing),
                'lines' => (int) $row->lines,
            ])->all();
    }

    /**
     * What is booked in a span, currency by currency, as text: what a later entry is noticed by.
     *
     * @return list<array{currency: string, lines: int, debit: string, credit: string}>
     */
    public static function totals(LegalEntity $entity, string $from, string $to): array
    {
        return self::counted($entity)
            ->whereBetween('entry_date', [$from, $to])
            ->groupBy('currency')->orderBy('currency')
            ->toBase()
            ->selectRaw('currency, count(*) as lines, SUM(debit)::text as debit, SUM(credit)::text as credit')
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency, 'lines' => (int) $row->lines,
                'debit' => (string) $row->debit, 'credit' => (string) $row->credit,
            ])->all();
    }

    /**
     * The files and typed entries of a span whose two sides do not come to the same.
     *
     * @return array{examined: int, found: list<array{import: int, name: ?string, on: string, currency: string, debit: string, credit: string, difference: string}>}
     */
    public static function unbalanced(LegalEntity $entity, string $from, string $to): array
    {
        $touched = self::counted($entity)->whereBetween('entry_date', [$from, $to])->distinct()->pluck('legal_accounting_import_id')->all();

        // The whole of each: one half of a file in these days and one half after them is no difference.
        $rows = self::counted($entity)
            ->whereIn('legal_accounting_import_id', $touched)
            ->join('legal_accounting_imports as brought', 'brought.id', '=', 'legal_accounting_entries.legal_accounting_import_id')
            ->groupBy('legal_accounting_import_id', 'brought.file_name', 'legal_accounting_entries.currency')
            ->havingRaw('SUM(debit) <> SUM(credit)')
            ->orderByRaw('max(entry_date) desc')->orderByDesc('legal_accounting_import_id')
            ->toBase()
            ->selectRaw('legal_accounting_import_id as import, brought.file_name as name, max(entry_date) as last_on, legal_accounting_entries.currency as currency,
                SUM(debit)::text as debit, SUM(credit)::text as credit, SUM(debit - credit)::text as difference')
            ->get();

        return ['examined' => count($touched), 'found' => $rows->map(static fn (object $row): array => [
            'import' => (int) $row->import, 'name' => $row->name, 'on' => substr((string) $row->last_on, 0, 10), 'currency' => (string) $row->currency,
            'debit' => (string) $row->debit, 'credit' => (string) $row->credit, 'difference' => (string) $row->difference,
        ])->all()];
    }

    /**
     * The answer to a question no entry can answer.
     *
     * @param  string  $what  one of the eight above
     */
    public static function doNotSay(string $what): Metric
    {
        $say = static fn (string $locale): string => (string) __('legal_books.do_not_say.'.$what, [], $locale);

        return Metric::missing(Unavailable::NOT_SAID_BY_OWN_ENTRIES, $say('en'), $say('ar'), ['read_from' => self::OWN_ENTRIES]);
    }

    /**
     * Which books this entity's figures are read from, and what is left out of them.
     *
     * @param  bool  $mayRead  whether how much there is and from when may be said
     * @return array{read_from: string, said: ?string, said_ar: ?string, entries_from: ?string, entries_to: ?string}
     */
    public static function standing(LegalEntity $entity, bool $mayRead = true): array
    {
        $onOdoo = EntityBooks::verifiedCompanies($entity) !== [];
        $days = self::areKept($entity)
            ? self::counted($entity)->toBase()->selectRaw('min(entry_date) as first_on, max(entry_date) as last_on')->first()
            : null;
        // Somebody's word that nothing was sold before the books on Odoo begin is no second set of books.
        $kept = $days !== null && (! $onOdoo || $days->first_on !== null);

        $said = match (true) {
            $onOdoo && $kept => 'odoo_and_not_own',
            $onOdoo => null,
            $kept => 'own_entries',
            default => 'neither',
        };

        return [
            'read_from' => match (true) {
                $onOdoo => self::ON_ODOO,
                $kept => self::OWN_ENTRIES,
                default => self::NONE,
            },
            'said' => $said === null ? null : (string) __('legal_books.read_from.'.$said, [], 'en'),
            'said_ar' => $said === null ? null : (string) __('legal_books.read_from.'.$said, [], 'ar'),
            'entries_from' => $mayRead ? $days?->first_on : null,
            'entries_to' => $mayRead ? $days?->last_on : null,
        ];
    }

    /**
     * The months of a span on which there was a company, those nobody said anything about, and those
     * somebody said were quiet. A month is kept or not as a whole, wherever in it the span begins.
     *
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    public static function monthsOf(LegalEntity $entity, string $from, string $to): array
    {
        $formed = $entity->formation_date?->toDateString();
        $first = CarbonImmutable::parse($formed !== null && $formed > $from ? $formed : $from)->startOfMonth();
        $last = CarbonImmutable::parse($to)->endOfMonth();

        $booked = self::counted($entity)
            ->whereBetween('entry_date', [$first->toDateString(), $last->toDateString()])
            ->toBase()->selectRaw("distinct to_char(entry_date, 'YYYY-MM') as month")->pluck('month')->flip();

        $words = LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->counts()
            ->where('kind', LegalAccountingImport::NOTHING_BOOKED)
            ->whereDate('covers_to', '>=', $first->toDateString())->whereDate('covers_from', '<=', $last->toDateString())
            ->get(['covers_from', 'covers_to']);

        [$months, $without, $quiet] = [[], [], []];

        for ($month = $first; $month->lessThanOrEqualTo($last); $month = $month->addMonthNoOverflow()) {
            $name = $month->format('Y-m');
            $months[] = $name;

            if ($booked->has($name)) {
                continue;
            }

            $isQuiet = $words->contains(static fn (LegalAccountingImport $word): bool => $word->covers_from->toDateString() <= $month->toDateString()
                && $word->covers_to->toDateString() >= $month->endOfMonth()->toDateString());

            $isQuiet ? $quiet[] = $name : $without[] = $name;
        }

        return [$months, $without, $quiet];
    }

    /** @return Builder<LegalAccountingEntry> */
    private static function counted(LegalEntity $entity): Builder
    {
        return LegalAccountingEntry::query()->accepted()->where('legal_accounting_entries.legal_entity_id', $entity->id);
    }

    /** @return Collection<int, \stdClass> */
    private static function dayByDay(LegalEntity $entity, string $from, string $to): Collection
    {
        return self::counted($entity)
            ->whereBetween('entry_date', [$from, $to])
            ->groupBy('entry_date', 'currency')->orderBy('entry_date')
            ->toBase()
            ->selectRaw("entry_date, currency, count(*) as lines,
                COALESCE(SUM(credit - debit) FILTER (WHERE account_type = 'income'), 0)::text as income,
                COALESCE(SUM(debit - credit) FILTER (WHERE account_type = 'expense'), 0)::text as expenses")
            ->get();
    }

    /** @return array{0: ?string, 1: ?ExchangeRates} what they are added up in, and at whose rates where not at those of the books */
    private static function addedIn(LegalEntity $entity, ?LimitCurrency $in): array
    {
        return $in?->isOfEachDay() ? [$in->code, $in->publishedEachDay()] : [self::currencyOf($entity), null];
    }

    /**
     * One side of them in one currency, each amount at the rate of its own day.
     *
     * @param  Collection<int, \stdClass>  $rows
     */
    private static function added(Collection $rows, string $side, ?string $currency, ?ExchangeRates $rates = null): Metric
    {
        if ($currency === null) {
            return Metric::missing(
                Unavailable::MISSING_EXCHANGE_RATE,
                (string) __('legal_books.figures.several_currencies', [], 'en'),
                (string) __('legal_books.figures.several_currencies', [], 'ar'),
            );
        }

        $sum = new MoneySum($currency, $rates ?? CurrencyConverter::make());

        foreach ($rows as $row) {
            if (! BigDecimal::of((string) $row->{$side})->isZero()) {
                $sum->add((string) $row->{$side}, (string) $row->currency, CarbonImmutable::parse((string) $row->entry_date));
            }
        }

        return Metric::summed($sum);
    }

    /**
     * Income and expenses of the files taken in, between two days.
     *
     * @return list<array{currency: string, income: BigDecimal, expenses: BigDecimal, lines: int, from: string, to: string}>
     */
    public static function between(int $entityId, string $from, string $to): array
    {
        return LegalAccountingEntry::query()->accepted()
            ->where('legal_entity_id', $entityId)
            ->whereBetween('entry_date', [$from, $to])
            ->groupBy('currency')->orderBy('currency')
            ->toBase()
            ->selectRaw("currency, count(*) as lines, min(entry_date) as first_day, max(entry_date) as last_day,
                COALESCE(SUM(credit - debit) FILTER (WHERE account_type = 'income'), 0)::text as income,
                COALESCE(SUM(debit - credit) FILTER (WHERE account_type = 'expense'), 0)::text as expenses")
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency,
                'income' => BigDecimal::of((string) $row->income),
                'expenses' => BigDecimal::of((string) $row->expenses),
                'lines' => (int) $row->lines,
                'from' => (string) $row->first_day,
                'to' => (string) $row->last_day,
            ])->all();
    }

    /**
     * What one file comes to on each side, whether or not it was taken in.
     *
     * A ledger that does not balance is shown as one that does not: it may be part of a longer one,
     * and whoever has the file knows.
     *
     * @return list<array{currency: string, debit: string, credit: string, balances: bool}>
     */
    public static function inFile(int $importId): array
    {
        return LegalAccountingEntry::query()
            ->where('legal_accounting_import_id', $importId)
            ->groupBy('currency')->orderBy('currency')
            ->toBase()
            ->selectRaw('currency, SUM(debit)::text as debit, SUM(credit)::text as credit, SUM(debit) = SUM(credit) as balances')
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency, 'debit' => (string) $row->debit,
                'credit' => (string) $row->credit, 'balances' => (bool) $row->balances,
            ])->all();
    }
}
