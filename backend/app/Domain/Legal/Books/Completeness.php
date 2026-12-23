<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityClock;
use App\Models\Approval;
use App\Models\ClosingPeriod;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalBookAttestation;
use App\Models\LegalBookBalance;
use App\Models\LegalBookExpectation;
use App\Models\LegalBookGap;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether the books a company keeps here are complete, month by month, on evidence.
 *
 * What a month is measured against is what the business of this one company is expected to leave in it, and
 * what papers say its accounts held. How many entries there are says nothing: one sale a year can be all
 * there was, and a hundred can be half of it. Balances are compared and never added to anything.
 */
final class Completeness
{
    /** The states of a span that a figure can be read from as a result. */
    public const FINAL = [MonthStanding::APPROVED];

    /**
     * @param  array{0: list<string>, 1: list<string>, 2: list<string>}|null  $known  what {@see OwnBooks::monthsOf()} said of the same days
     * @return list<MonthStanding> the months on which there was a company, the earliest first
     */
    public static function of(LegalEntity $entity, string $from, string $to, ?array $known = null): array
    {
        [$months, $without, $quiet] = $known ?? OwnBooks::monthsOf($entity, $from, $to);

        if ($months === []) {
            return [];
        }

        $entityId = (int) $entity->id;
        $today = (new EntityClock)->date($entity)->toDateString();
        [$first, $last] = [$months[0].'-01', CarbonImmutable::parse(end($months).'-01')->endOfMonth()->toDateString()];

        $expected = LegalBookExpectation::query()->where('legal_entity_id', $entityId)->whereNull('ended_at')->orWhere(static fn ($ended) => $ended
            ->where('legal_entity_id', $entityId)->whereNotNull('ended_at')->whereNotNull('last_month'))->orderBy('id')->get();
        $balances = LegalBookBalance::query()->where('legal_entity_id', $entityId)->whereNull('withdrawn_at')->whereDate('on_day', '<=', $last)->orderBy('on_day')->get();
        $gaps = LegalBookGap::query()->where('legal_entity_id', $entityId)->whereDate('month', '>=', $first)->whereDate('month', '<=', $last)->orderBy('id')->get()
            ->groupBy(static fn (LegalBookGap $gap): string => $gap->month->format('Y-m'));
        $words = LegalBookAttestation::query()->where('legal_entity_id', $entityId)->whereNotNull('approved_at')->whereNull('withdrawn_at')
            ->whereDate('month', '>=', $first)->whereDate('month', '<=', $last)->orderBy('id')->get()
            ->keyBy(static fn (LegalBookAttestation $word): string => $word->month->format('Y-m'));

        $records = self::records($entityId, $first, $last);
        $waiting = LegalAccountingImport::query()->where('legal_entity_id', $entityId)->whereIn('state', LegalAccountingImport::WAITING)
            ->whereDate('covers_to', '>=', $first)->whereDate('covers_from', '<=', $last)->get(['id', 'covers_from', 'covers_to']);
        $said = LegalAccountingImport::query()->where('legal_entity_id', $entityId)->counts()->where('kind', LegalAccountingImport::NOTHING_BOOKED)
            ->whereDate('covers_to', '>=', $first)->whereDate('covers_from', '<=', $last)->get(['id', 'covers_from', 'covers_to', 'before_the_rule', 'evidence_document_id']);
        $moved = $expected->isEmpty() && $balances->isEmpty() ? collect() : self::moved($entityId, $last);
        $closed = self::closed($entityId, $first, $last);
        $shown = self::compared($balances, $moved);
        $standings = [];

        foreach ($months as $month) {
            $standings[] = self::one(
                $month, $today, in_array($month, $without, true), $records->get($month), $moved->get($month, collect()), $expected, $shown,
                $gaps->get($month, collect()),
                self::in($waiting, $month), in_array($month, $quiet, true) ? self::in($said, $month) : collect(),
                $words->get($month), in_array($month, $closed, true),
            );
        }

        return $standings;
    }

    /**
     * How a span stands as a whole, which is as its least sure month does. A span some of whose months hold
     * nothing is a part and not nothing.
     *
     * @param  list<MonthStanding>  $months
     */
    public static function together(array $months): string
    {
        $states = array_unique(array_column($months, 'state'));

        if ($states === []) {
            return MonthStanding::NO_DATA;
        }

        usort($states, static fn (string $one, string $other): int => MonthStanding::rank($one) <=> MonthStanding::rank($other));

        return $states[0] === MonthStanding::NO_DATA && count($states) > 1 ? MonthStanding::PARTIAL : $states[0];
    }

    /**
     * What the earlier months held and nobody is asked for yet, for somebody to say yes or no to. Nothing
     * is expected of a company until somebody said so.
     *
     * @return list<array{kind: string, code: ?string, name: string, type: string, every_months: int, in_months: int, of_months: int}>
     */
    public static function proposed(LegalEntity $entity, CarbonImmutable $today): array
    {
        $last = $today->startOfMonth()->subDay();
        $first = $last->startOfMonth()->subMonthsNoOverflow(11);
        $of = count(OwnBooks::monthsOf($entity, $first->toDateString(), $last->toDateString())[0]);
        $known = LegalBookExpectation::query()->where('legal_entity_id', $entity->id)->whereNull('ended_at')->get()
            ->map(static fn (LegalBookExpectation $one): string => $one->kind.' '.AccountsClosed::nameOf($one->account_code, $one->account_name))->all();

        return LegalAccountingEntry::query()->accepted()->where('legal_accounting_entries.legal_entity_id', $entity->id)
            ->whereBetween('entry_date', [$first->toDateString(), $last->toDateString()])->toBase()
            ->selectRaw('account_code, max(account_name) as account_name, max(account_type) as account_type, array_to_json(array_agg(distinct (extract(year from entry_date) * 12 + extract(month from entry_date))::int)) as months')
            ->groupByRaw('account_code, case when account_code is null then lower(account_name) end')->orderByRaw('max(account_type), max(account_name)')->limit(100)->get()
            ->map(static function (object $row) use ($of): array {
                /** @var list<int> $months */
                $months = json_decode((string) $row->months, true);
                sort($months);
                $holds = in_array($row->account_type, ['asset', 'liability'], true);

                return [
                    'kind' => $holds ? LegalBookExpectation::BALANCE : LegalBookExpectation::ENTRY,
                    'code' => $row->account_code, 'name' => (string) $row->account_name, 'type' => (string) $row->account_type,
                    // What an account holds can be shown every month. How often something is booked is read off
                    // the months it was booked in, and said to be once a year where it was seen once.
                    'every_months' => $holds ? 1 : self::howOften($months), 'in_months' => count($months), 'of_months' => $of,
                ];
            })
            ->reject(static fn (array $one): bool => in_array($one['kind'].' '.AccountsClosed::nameOf($one['code'], $one['name']), $known, true))
            ->values()->all();
    }

    /** @param  list<int>  $months  each as a count of months, in order */
    private static function howOften(array $months): int
    {
        $apart = [];

        for ($at = 1; $at < count($months); $at++) {
            $apart[] = $months[$at] - $months[$at - 1];
        }

        return $apart === [] ? 12 : min(12, max($apart));
    }

    /**
     * @param  Collection<int, object>  $moved
     * @param  Collection<int, LegalBookExpectation>  $expected
     * @param  array<int, array{balance: LegalBookBalance, agrees: bool, off: BigDecimal}>  $shown
     * @param  Collection<int, LegalBookGap>  $gaps
     * @param  Collection<int, LegalAccountingImport>  $waiting
     * @param  Collection<int, LegalAccountingImport>  $quiet
     */
    private static function one(
        string $month, string $today, bool $isEmpty, ?object $records, Collection $moved, Collection $expected, array $shown,
        Collection $gaps, Collection $waiting, Collection $quiet, ?LegalBookAttestation $word, bool $isClosed,
    ): MonthStanding {
        $end = CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
        $due = $expected->filter(static fn (LegalBookExpectation $one): bool => self::isDue($one, $month));
        $here = array_filter($shown, static fn (array $one): bool => $one['balance']->on_day->toDateString() === $end);
        $accepted = $gaps->filter(static fn (LegalBookGap $gap): bool => $gap->standing($today) === LegalBookGap::ACCEPTED);
        $booked = $moved->keyBy(static fn (object $row): string => AccountsClosed::nameOf($row->account_code, $row->account_name));
        $held = [];

        foreach ($here as $one) {
            $held[AccountsClosed::nameOf($one['balance']->account_code, $one['balance']->account_name)] = true;
        }

        $items = [];
        $missing = 0;

        foreach ($due as $one) {
            $name = AccountsClosed::nameOf($one->account_code, $one->account_name);
            $met = $one->kind === LegalBookExpectation::BALANCE ? isset($held[$name]) : $booked->has($name);
            $named = ! $met && $accepted->contains('expectation_id', $one->id);
            $missing += $met || $named ? 0 : 1;
            $items[] = ['what' => $one->kind, 'id' => (int) $one->id, 'account' => $name, 'code' => $one->account_code, 'name' => $one->account_name, 'met' => $met, 'accepted' => $named];
        }

        $off = 0;

        foreach ($here as $one) {
            $named = ! $one['agrees'] && $accepted->contains('balance_id', $one['balance']->id);
            $off += $one['agrees'] || $named ? 0 : 1;
            $items[] = [
                'what' => 'shown', 'id' => (int) $one['balance']->id, 'code' => $one['balance']->account_code, 'name' => $one['balance']->account_name,
                'account' => AccountsClosed::nameOf($one['balance']->account_code, $one['balance']->account_name),
                'met' => $one['agrees'], 'accepted' => $named, 'off' => (string) $one['off'],
            ];
        }

        $agreed = count(array_filter($here, static fn (array $one): bool => $one['agrees']));
        $open = $gaps->filter(static fn (LegalBookGap $gap): bool => $gap->standing($today) === LegalBookGap::OPEN)->count();
        $short = self::reasons(['expected_missing' => $missing, 'balance_differs' => $off, 'gap_open' => $open, 'records_waiting' => $waiting->count()]);
        $unsure = self::reasons([
            'not_over' => $end >= $today ? 1 : 0,
            'nothing_expected' => $due->isEmpty() ? 1 : 0,
            'no_balance_shown' => $here === [] ? 1 : 0,
        ]);
        $takenOn = self::reasons([
            'before_the_rule' => (int) ($records->before_the_rule ?? 0) + $quiet->where('before_the_rule', true)->count(),
            'without_paper' => (int) ($records->without_paper ?? 0) + $quiet->whereNull('evidence_document_id')->count(),
        ]);
        $digest = hash('sha256', (string) json_encode([
            $month, $records->ids ?? null, $quiet->pluck('id')->sort()->values()->all(),
            $due->map(static fn (LegalBookExpectation $one): array => [(int) $one->id, $one->kind, $one->every_months])->values()->all(),
            array_map(static fn (array $one): array => [(int) $one['balance']->id, (string) $one['off']], array_values($here)),
            $accepted->pluck('id')->sort()->values()->all(), $gaps->whereNotNull('settled_at')->pluck('id')->sort()->values()->all(),
        ], JSON_THROW_ON_ERROR));

        $state = match (true) {
            $isEmpty => MonthStanding::NO_DATA,
            $short !== [] => MonthStanding::PARTIAL,
            $unsure !== [] || $takenOn !== [] => MonthStanding::UNVERIFIED,
            default => MonthStanding::RECONCILED,
        };
        // A yes was to what the month rested on that day. Once that is something else it says nothing.
        $isSaid = $word !== null && hash_equals($word->evidence_digest, $digest) && $unsure === [];
        $isHigh = in_array($state, [MonthStanding::UNVERIFIED, MonthStanding::RECONCILED], true);

        return new MonthStanding(
            month: $month,
            state: $isHigh && ($isSaid || $isClosed) ? MonthStanding::APPROVED : $state,
            reasons: $isEmpty ? [['code' => 'nothing_known', 'count' => 1], ...self::reasons(['records_waiting' => $waiting->count()])] : [...$short, ...$unsure, ...$takenOn],
            evidence: [
                'expected' => $due->count(), 'answered' => $due->count() - $missing, 'balances' => count($here), 'agreed' => $agreed,
                'gaps_accepted' => $accepted->count(), 'accounts' => (int) ($records->accounts ?? 0), 'accounts_shown' => count($held),
            ],
            items: $items,
            digest: $digest,
            attestationId: $isHigh && $isSaid ? (int) $word?->id : null,
            isClosed: $isHigh && $isClosed,
        );
    }

    public static function isDue(LegalBookExpectation $one, string $month): bool
    {
        $day = $month.'-01';
        $apart = (((int) substr($month, 0, 4)) * 12 + (int) substr($month, 5, 2)) - ($one->first_month->year * 12 + $one->first_month->month);

        return $apart >= 0 && ($one->last_month === null || $one->last_month->toDateString() >= $day) && $apart % max(1, $one->every_months) === 0;
    }

    /**
     * Each balance a paper shows beside what the books say moved since the one before it. The first of an
     * account is measured from nothing, unless it was shown before the account was ever used: then it is
     * what the account began with, and there is nothing yet to measure it against.
     *
     * @param  Collection<int, LegalBookBalance>  $balances  in the order of their days
     * @param  Collection<string, Collection<int, object>>  $moved
     * @return array<int, array{balance: LegalBookBalance, agrees: bool, off: BigDecimal}>
     */
    private static function compared(Collection $balances, Collection $moved): array
    {
        $byAccount = [];

        foreach ($moved as $month => $rows) {
            foreach ($rows as $row) {
                $byAccount[AccountsClosed::nameOf($row->account_code, $row->account_name)][$row->currency][$month] = BigDecimal::of((string) $row->moved);
            }
        }

        $before = [];
        $compared = [];

        foreach ($balances as $balance) {
            $name = AccountsClosed::nameOf($balance->account_code, $balance->account_name);
            $month = $balance->on_day->format('Y-m');
            $last = $before[$name][$balance->currency] ?? null;
            $since = array_filter(
                $byAccount[$name][$balance->currency] ?? [],
                static fn (string $in): bool => $in <= $month && ($last === null || $in > $last[0]),
                ARRAY_FILTER_USE_KEY,
            );
            $shown = BigDecimal::of((string) $balance->amount);
            $movement = array_reduce($since, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());
            $isWhatItBeganWith = $last === null && $since === [];
            $off = $isWhatItBeganWith ? BigDecimal::zero() : $shown->minus($last[1] ?? BigDecimal::zero())->minus($movement);

            $compared[] = ['balance' => $balance, 'agrees' => $off->isZero(), 'off' => $off];
            $before[$name][$balance->currency] = [$month, $shown];
        }

        return $compared;
    }

    /** @return Collection<string, Collection<int, object>> what each account came to in each month */
    private static function moved(int $entityId, string $last): Collection
    {
        return LegalAccountingEntry::query()->accepted()->where('legal_accounting_entries.legal_entity_id', $entityId)->whereDate('entry_date', '<=', $last)
            ->toBase()->selectRaw("to_char(entry_date, 'YYYY-MM') as month, account_code, case when account_code is null then lower(account_name) else '' end as account_name, currency, sum(debit - credit)::text as moved")
            ->groupByRaw('1, 2, 3, 4')->get()->groupBy('month');
    }

    /** @return Collection<string, object> what each month's entries came in with */
    private static function records(int $entityId, string $first, string $last): Collection
    {
        return DB::table('legal_accounting_entries as line')->join('legal_accounting_imports as record', 'record.id', '=', 'line.legal_accounting_import_id')
            ->where('line.legal_entity_id', $entityId)->where('record.legal_entity_id', $entityId)->where('record.state', LegalAccountingImport::ACCEPTED)
            ->whereBetween('line.entry_date', [$first, $last])
            ->selectRaw("to_char(line.entry_date, 'YYYY-MM') as month,
                count(distinct record.id) filter (where record.before_the_rule) as before_the_rule,
                count(distinct record.id) filter (where record.evidence_document_id is null and record.reverses_id is null) as without_paper,
                string_agg(distinct record.id::text, ',' order by record.id::text) as ids,
                count(distinct coalesce(line.account_code, lower(line.account_name))) filter (where line.account_type in ('asset', 'liability')) as accounts")
            ->groupByRaw('1')->get()->keyBy('month');
    }

    /**
     * The months inside a period of these books that was closed since completeness is part of what is signed.
     *
     * @return list<string>
     */
    private static function closed(int $entityId, string $first, string $last): array
    {
        $months = [];
        $periods = ClosingPeriod::query()->whereNull('company_id')->where('legal_entity_id', $entityId)->where('status', ClosingLifecycle::APPROVED)
            ->whereDate('period_start', '<=', $last)->whereDate('period_end', '>=', $first)
            ->whereNotExists(static fn ($earlier) => $earlier->from('legal_book_earlier_closes as earlier')->whereColumn('earlier.closing_period_id', 'legal_closing_periods.id')
                ->whereNotExists(static fn ($again) => $again->from('approvals')->whereColumn('approvals.subject_id', 'legal_closing_periods.id')
                    ->where('approvals.subject_type', (new ClosingPeriod)->approvalSubjectType())->where('approvals.operation', ApprovalOperation::CLOSING_APPROVE)
                    ->where('approvals.status', Approval::APPROVED)->whereColumn('approvals.id', '>', 'earlier.last_approval_id')))
            ->get(['id', 'period_start', 'period_end']);

        foreach ($periods as $period) {
            for ($month = $period->period_start->startOfMonth(); $month->lessThanOrEqualTo($period->period_end); $month = $month->addMonthNoOverflow()) {
                // Half a month that was closed is not a month that was.
                if ($month->greaterThanOrEqualTo($period->period_start) && $month->endOfMonth()->toDateString() <= $period->period_end->toDateString()) {
                    $months[] = $month->format('Y-m');
                }
            }
        }

        return $months;
    }

    /**
     * @param  Collection<int, LegalAccountingImport>  $records
     * @return Collection<int, LegalAccountingImport> those that say something of a month
     */
    private static function in(Collection $records, string $month): Collection
    {
        return $records->filter(static fn (LegalAccountingImport $one): bool => $one->covers_from?->format('Y-m') <= $month && $one->covers_to?->format('Y-m') >= $month)->values();
    }

    /**
     * @param  array<string, int>  $counted
     * @return list<array{code: string, count: int}>
     */
    private static function reasons(array $counted): array
    {
        $found = [];

        foreach ($counted as $code => $count) {
            if ($count > 0) {
                $found[] = ['code' => $code, 'count' => $count];
            }
        }

        return $found;
    }
}
