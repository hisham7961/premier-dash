<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Models\AccountingEntryLine;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one company's bank, card and cash accounts held at the end of a month, twice: as the
 * statements in Odoo say, and as the ledger says.
 *
 * Odoo orders statements and their lines by one key that begins with the day of the line, and not by
 * their dates: a bank can issue two statements on one day. That key is what decides here which
 * statement was the last one on a given day.
 */
final readonly class BankBalances
{
    /** The journals Odoo keeps statement lines in. A cash box is counted, so it can have them too. */
    public const JOURNALS = ['bank', 'credit', 'cash'];

    /** Those with somebody on the other side who issues a statement. */
    private const WITH_A_BANK = ['bank', 'credit'];

    // ─── How a month end stands ───

    /** Both sides are known, and may be held against each other. */
    public const COMPARED = 'compared';

    /** Nothing from the bank is recorded for the month, so there is no balance of its to compare either. */
    public const WITHOUT_THE_BANK = 'without_the_bank';

    /** The account holds several currencies, and has no one balance. */
    public const SEVERAL_CURRENCIES = 'several_currencies';

    /** No statement says what the account held on the day. */
    public const NOT_STATED = 'not_stated';

    // ─── Why an account has no month end at all ───

    /** Nothing ever went through it. */
    public const UNUSED = 'unused';

    /** A cash box nobody draws up a statement for. */
    public const NONE_EXPECTED = 'none_expected';

    /** Odoo names no account of the ledger for the journal. */
    public const NO_ACCOUNT = 'no_account';

    /** Two journals are kept on the account. */
    public const SHARED = 'shared';

    /** The journal serves another company as well, or its lines came without their order. */
    public const HELD_IN_PART = 'held_in_part';

    /**
     * @param  Collection<int, object>  $journals  by Odoo id
     * @param  Collection<int, object>  $statements  in the order the bank issued them, journal by journal
     */
    private function __construct(
        private CompanyBooks $books,
        public Collection $journals,
        public Collection $statements,
        private string $until,
    ) {}

    /**
     * @param  string  $until  the last day looked at
     * @param  bool  $stated  whether the statements themselves were copied, and not only their lines
     */
    public static function of(CompanyBooks $books, string $until, bool $stated): self
    {
        return new self($books, self::readJournals($books), $stated ? self::readStatements($books, $until) : collect(), $until);
    }

    /**
     * Every account at every one of these month ends.
     *
     * `bank` is null where no statement says what the account held, `books` where the account has no
     * one balance, and `recorded` is false where the bank's side of the month is empty. `arose` is the
     * part of the difference that was not there a month earlier: the same difference stands at every
     * later month end until it is put right.
     *
     * `aside` is every account in use that has no month end to compare, each with why.
     *
     * @param  list<string>  $ends  as `2026-03-31`, in order
     * @return array{months: list<object>, aside: list<object>, not_comparable: int}
     */
    public function atMonthEnds(array $ends): array
    {
        $months = [];
        $aside = [];
        $notComparable = 0;

        if ($ends === []) {
            return ['months' => [], 'aside' => [], 'not_comparable' => 0];
        }

        $ledger = $this->ledger();
        $recorded = $this->recordedMonths();
        $since = $this->recordedSince();
        $inPart = $this->heldInPart();
        $named = $this->journals->whereNotNull('account')->countBy('account')->all();
        $before = CarbonImmutable::parse($ends[0])->startOfMonth()->subDay()->toDateString();

        foreach ($this->journals as $id => $journal) {
            $posted = $journal->account === null ? [] : ($ledger[$journal->account] ?? []);
            $seen = $recorded[$id] ?? [];
            $issued = $this->statements->where('journal_odoo_id', $id);

            // An account with several currencies on it has no one balance, and still has months.
            $single = $this->holdsOneMoney($posted, $journal);
            $why = match (true) {
                $posted === [] && $seen === [] && ($journal->account !== null || ! $journal->active) => self::UNUSED,
                // None is expected of it.
                ! in_array($journal->type, self::WITH_A_BANK, true) && $issued->isEmpty() => self::NONE_EXPECTED,
                $journal->account === null => self::NO_ACCOUNT,
                $named[$journal->account] > 1 => self::SHARED,
                isset($inPart[$id]) => self::HELD_IN_PART,
                default => null,
            };

            if ($why !== null) {
                $notComparable += in_array($why, [self::NO_ACCOUNT, self::SHARED, self::HELD_IN_PART], true) ? 1 : 0;

                if ($why !== self::UNUSED || $journal->active) {
                    $aside[] = (object) [
                        'journal_odoo_id' => (int) $id,
                        'on_date' => end($ends),
                        'kept_in' => $journal->kept_in,
                        'books' => $journal->account === null || ! $single ? null : (string) $this->inTheBooks($posted, $journal, end($ends))[0],
                        'why' => $why,
                    ];
                }

                continue;
            }

            $notComparable += $single ? 0 : 1;
            [$earlier] = $this->inTheBooks($posted, $journal, $before);
            $last = $single ? self::atTheBank($issued, $since, $before)?->minus($earlier) : null;

            foreach ($ends as $end) {
                $month = substr($end, 0, 7);
                [$balance, $moved] = $this->inTheBooks($posted, $journal, $end);
                $bank = $single ? self::atTheBank($issued, $since, $end) : null;
                $difference = $bank?->minus($balance);
                $months[] = (object) [
                    'journal_odoo_id' => (int) $id,
                    'reference' => $journal->label.' '.$month,
                    'on_date' => $end,
                    'journal' => $journal->label,
                    'kept_in' => $journal->kept_in,
                    'issues_statements' => in_array($journal->type, self::WITH_A_BANK, true),
                    'recorded' => isset($seen[$month]) || self::runsOver($issued, $month),
                    'moved' => $moved,
                    'books' => $single ? (string) $balance : null,
                    'bank' => $bank === null ? null : (string) $bank,
                    'difference' => $difference === null ? null : (string) $difference,
                    'arose' => $difference === null || $last === null ? null : (string) $difference->minus($last),
                ];
                $last = $difference;
            }
        }

        return [
            'months' => $months,
            'aside' => $aside,
            'not_comparable' => $notComparable + self::unnamed($ledger, $named, $ends),
        ];
    }

    /** How one of those month ends stands, for whoever compares the two sides and whoever shows them. */
    public static function standing(object $month): string
    {
        return match (true) {
            ! $month->recorded && $month->issues_statements => self::WITHOUT_THE_BANK,
            $month->books === null => self::SEVERAL_CURRENCIES,
            // A cash box nobody counted in this month is held against no older count.
            ! $month->recorded || $month->difference === null => self::NOT_STATED,
            default => self::COMPARED,
        };
    }

    /** @return Collection<int, object> each with the currency it is kept in */
    private static function readJournals(CompanyBooks $books): Collection
    {
        return $books->everMirrored('journals', 'j')
            ->whereIn('j.type', self::JOURNALS)
            ->orderBy('j.type')
            ->orderBy('j.code')
            ->orderBy('j.odoo_id')
            ->get(['j.odoo_id', 'j.code', 'j.type', 'j.active', 'j.default_account_odoo_id as account', 'j.currency_code'])
            ->each(static function (object $journal) use ($books): void {
                $journal->kept_in = strtoupper((string) ($journal->currency_code ?: $books->currency));
                // By its code. A bank journal is often named after the number of the account.
                $journal->label = (string) ($journal->code ?: $journal->odoo_id);
            })
            ->keyBy('odoo_id');
    }

    /**
     * Every statement that had begun by then, and what the one before it ended with.
     *
     * @return Collection<int, object>
     */
    private static function readStatements(CompanyBooks $books, string $until): Collection
    {
        $lines = $books->table('bank_statement_lines', 'b')
            ->whereNotNull('b.statement_odoo_id')
            ->groupBy('b.statement_odoo_id')
            ->selectRaw('b.statement_odoo_id, max(b.date) as last_day');

        return $books->table('bank_statements', 's')
            ->join('journals as j', static fn (JoinClause $join) => $join
                ->on('j.odoo_id', '=', 's.journal_odoo_id')
                ->on('j.odoo_connection_id', '=', 's.odoo_connection_id')
                ->on('j.company_id', '=', 's.company_id'))
            ->leftJoinSub($lines, 'l', 'l.statement_odoo_id', '=', 's.odoo_id')
            ->whereIn('j.type', self::JOURNALS)
            ->whereRaw("s.order_key ~ '^[0-9]{8}'")
            ->whereRaw('left(s.order_key, 8) <= ?', [str_replace('-', '', $until)])
            ->orderBy('s.journal_odoo_id')
            ->orderBy('s.order_key')
            ->select(['s.id as record_id', 's.odoo_id', 's.journal_odoo_id', 's.opening_balance', 's.stated_balance', 's.computed_balance'])
            ->selectRaw('coalesce(j.code, j.odoo_id::text) as journal, upper(coalesce(s.currency_code, j.currency_code, ?)) as currency', [$books->currency])
            ->selectRaw("to_date(left(s.order_key, 8), 'YYYYMMDD') as first_day, coalesce(l.last_day, s.date) as last_day, coalesce(s.date, l.last_day) as on_date")
            ->selectRaw('lag(s.stated_balance) over (partition by s.journal_odoo_id order by s.order_key) as closed_before')
            ->get();
    }

    /**
     * What was posted to the accounts of the journals, and to any other the chart calls bank or cash,
     * by month and by the currency of the lines.
     *
     * @return array<int, list<object>> account => its months
     */
    private function ledger(): array
    {
        return $this->books->table('accounting_entry_lines', 'l')
            ->where('l.move_state', 'posted')
            ->where(fn (Builder $either): Builder => $either
                ->whereIn('l.account_odoo_id', $this->journals->pluck('account')->filter()->unique()->values()->all())
                ->orWhereIn('l.account_type', AccountingEntryLine::LIQUIDITY_TYPES))
            ->where('l.date', '<=', $this->until)
            ->groupByRaw('1, 2, 3')
            ->selectRaw("l.account_odoo_id as account, to_char(l.date, 'YYYY-MM') as month")
            ->selectRaw('upper(coalesce(l.currency_code, ?)) as currency, count(*) as lines', [$this->books->currency])
            ->selectRaw('coalesce(sum(l.balance::numeric), 0) as balance, coalesce(sum(l.amount_currency::numeric), 0) as amount_currency')
            ->get()
            ->groupBy('account')
            ->map(static fn (Collection $rows): array => $rows->all())
            ->all();
    }

    /** @return array<int, array<string, true>> journal => the months the bank recorded something in */
    private function recordedMonths(): array
    {
        $months = [];

        foreach ($this->books->table('bank_statement_lines', 'b')
            ->where('b.date', '<=', $this->until)
            ->whereNotNull('b.journal_odoo_id')
            ->distinct()
            ->selectRaw("b.journal_odoo_id as journal, to_char(b.date, 'YYYY-MM') as month")
            ->get() as $row) {
            $months[(int) $row->journal][$row->month] = true;
        }

        return $months;
    }

    /**
     * What the bank recorded from the first line of each statement up to the next statement, by month,
     * apart for the lines the statement holds and those that belong to none.
     *
     * Only lines whose entry is posted, which is how Odoo counts a balance itself.
     *
     * @return array<int, list<object>> statement => its months
     */
    private function recordedSince(): array
    {
        if ($this->statements->isEmpty()) {
            return [];
        }

        $begunLast = $this->books->table('bank_statements', 's')
            ->whereColumn('s.journal_odoo_id', 'b.journal_odoo_id')
            ->whereColumn('s.order_key', '<=', 'b.order_key')
            ->orderByDesc('s.order_key')
            ->limit(1)
            ->select('s.odoo_id');

        return $this->books->table('bank_statement_lines', 'b')
            ->join('accounting_entries as e', static fn (JoinClause $join) => $join
                ->on('e.odoo_id', '=', 'b.entry_odoo_id')
                ->on('e.odoo_connection_id', '=', 'b.odoo_connection_id'))
            ->joinLateral($begunLast, 's')
            ->whereNull('e.removed_at')
            ->where('e.state', 'posted')
            ->where('b.date', '<=', $this->until)
            ->groupByRaw('1, 2, 3')
            ->selectRaw("s.odoo_id as statement, to_char(b.date, 'YYYY-MM') as month")
            ->selectRaw('(b.statement_odoo_id is not distinct from s.odoo_id) as inside, sum(b.amount::numeric) as amount')
            ->get()
            ->groupBy('statement')
            ->map(static fn (Collection $rows): array => $rows->all())
            ->all();
    }

    /**
     * The journals of which only a part is here: another company of the same Odoo account has lines in
     * them as well, or Odoo did not say in which order the lines came.
     *
     * @return array<int, true>
     */
    private function heldInPart(): array
    {
        return DB::table('bank_statement_lines as b')
            ->where('b.odoo_connection_id', $this->books->connectionId)
            ->whereIn('b.journal_odoo_id', $this->journals->keys()->all())
            ->whereNull('b.removed_at')
            ->where(fn (Builder $either): Builder => $either
                ->where('b.company_id', '<>', $this->books->companyId)
                ->orWhereNull('b.order_key'))
            ->distinct()
            ->pluck('b.journal_odoo_id')
            ->mapWithKeys(static fn (mixed $journal): array => [(int) $journal => true])
            ->all();
    }

    /**
     * Accounts of bank and cash that moved in these months and that no journal names, so that no
     * statement can be about them.
     *
     * @param  array<int, list<object>>  $ledger
     * @param  array<int, int>  $named
     * @param  list<string>  $ends
     */
    private static function unnamed(array $ledger, array $named, array $ends): int
    {
        $months = array_map(static fn (string $end): string => substr($end, 0, 7), $ends);

        return count(array_filter(
            array_diff_key($ledger, $named),
            static fn (array $posted): bool => array_intersect(array_column($posted, 'month'), $months) !== [],
        ));
    }

    /**
     * An account kept in another currency has a balance in it only if everything on it is in it. One
     * kept in the company's own has its balance in that, whatever its lines were in.
     *
     * @param  list<object>  $posted
     */
    private function holdsOneMoney(array $posted, object $journal): bool
    {
        return $journal->kept_in === $this->books->currency
            || array_filter($posted, static fn (object $row): bool => $row->currency !== $journal->kept_in) === [];
    }

    /**
     * @param  list<object>  $posted
     * @return array{0: BigDecimal, 1: int} the balance on that day, and how many lines its month has
     */
    private function inTheBooks(array $posted, object $journal, string $end): array
    {
        $month = substr($end, 0, 7);
        $balance = BigDecimal::zero();
        $lines = 0;

        foreach ($posted as $row) {
            if ($row->month <= $month) {
                $balance = $balance->plus((string) ($journal->kept_in === $this->books->currency ? $row->balance : $row->amount_currency));
            }

            $lines += $row->month === $month ? (int) $row->lines : 0;
        }

        return [$balance, $lines];
    }

    /**
     * What the bank says an account held on that day: the last statement that had begun by then, and
     * what it recorded between that statement's own balance and the day.
     *
     * @param  Collection<int, object>  $issued  the statements of the account, in order
     * @param  array<int, list<object>>  $since
     */
    private static function atTheBank(Collection $issued, array $since, string $end): ?BigDecimal
    {
        $last = $issued->last(static fn (object $statement): bool => $statement->first_day <= $end);

        if ($last === null) {
            return null;
        }

        // One that had ended states the balance itself. One still running states where it began.
        $ended = $last->last_day !== null && $last->last_day <= $end;
        $balance = BigDecimal::of((string) ($ended ? $last->stated_balance : $last->opening_balance));

        foreach ($since[$last->odoo_id] ?? [] as $row) {
            if ($row->month <= substr($end, 0, 7) && ! ($ended && $row->inside)) {
                $balance = $balance->plus((string) $row->amount);
            }
        }

        return $balance;
    }

    /** @param  Collection<int, object>  $issued */
    private static function runsOver(Collection $issued, string $month): bool
    {
        return $issued->contains(static fn (object $statement): bool => substr((string) $statement->first_day, 0, 7) <= $month
            && substr((string) $statement->last_day, 0, 7) >= $month);
    }
}
