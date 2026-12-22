<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Turns "these records meet this condition" into a finding, the same way for every check.
 *
 * Every condition query selects the same names: `record_id`, `odoo_id`, `reference`, `on_date`,
 * `amount` and `currency`, plus whatever its own description reads. From that one shape come the
 * four things a hand-written check tends to get wrong one at a time: an exact count beside capped
 * examples, the months the finding is about, an amount per currency rather than one sum across
 * them, and an identity that lets a later run recognise the same record.
 *
 * A query that groups several months into one row selects `months` as well, a comma-separated list
 * of `2026-03`. What it finds is about each of those months, and is marked `month_by_month`: it may
 * be put right in one of them and stand in another. Everything else is about one day.
 */
final class Suspects
{
    /** @var list<array{condition: string, kind: string, said: array{en: string, ar: string}, rows: list<array<string, mixed>>, affected: int, amounts: array<string, string>, periods: list<string>}> */
    private array $groups = [];

    public function __construct(private readonly CompanyBooks $books) {}

    /**
     * @param  string  $kind  what the record is, for its identity: `invoice`, `payment`, `account`…
     * @param  array{en: string, ar: string}  $said  the condition, in one sentence
     * @param  ?Closure(object): array<string, mixed>  $describe  more fields for the evidence row
     */
    public function add(
        string $condition,
        string $kind,
        array $said,
        Builder $rows,
        ?Closure $describe = null,
        bool $monthsAreListed = false,
    ): self {
        // One pass gives the count, the months and the totals, so a check that finds nothing has
        // read its condition once.
        $totals = DB::query()->fromSub(clone $rows, 's')
            ->selectRaw('s.currency, '.($monthsAreListed ? 's.months' : "to_char(s.on_date, 'YYYY-MM')").' as months')
            ->selectRaw('count(*) as found, sum(abs(s.amount::numeric)) as total')
            ->groupByRaw('1, 2')
            ->orderByRaw('1, 2')
            ->get();

        $affected = (int) $totals->sum('found');

        if ($affected === 0) {
            return $this;
        }

        $amounts = [];
        $periods = [];

        foreach ($totals as $row) {
            foreach (array_filter(explode(',', (string) $row->months)) as $month) {
                $periods[$month] = true;
            }

            if ($row->total !== null && (string) $row->currency !== '') {
                $held = BigDecimal::of($amounts[(string) $row->currency] ?? '0');
                $amounts[(string) $row->currency] = (string) $held->plus((string) $row->total);
            }
        }

        ksort($periods);

        $examples = DB::query()->fromSub(clone $rows, 's')
            ->select('s.*')
            ->orderByRaw('abs(s.amount::numeric) desc nulls last')
            ->orderBy('s.on_date')
            ->orderBy('s.odoo_id')
            ->orderBy('s.reference')
            ->limit($this->books->evidenceLimit)
            ->get();

        $this->groups[] = [
            'condition' => $condition,
            'kind' => $kind,
            'said' => $said,
            'rows' => $examples->map(fn (object $row): array => $this->evidence($condition, $kind, $said, $row, [
                ...($describe === null ? [] : $describe($row)),
                ...($monthsAreListed ? ['month_by_month' => true] : []),
            ]))->all(),
            'affected' => $affected,
            'amounts' => $amounts,
            'periods' => array_keys($periods),
        ];

        return $this;
    }

    /**
     * The same, for records a check worked out in PHP because SQL could not decide them.
     *
     * @param  array{en: string, ar: string}  $said
     * @param  list<object>  $rows  every one of them, each with the names a condition query selects
     * @param  ?Closure(object): array<string, mixed>  $describe
     */
    public function addListed(string $condition, string $kind, array $said, array $rows, ?Closure $describe = null): self
    {
        if ($rows === []) {
            return $this;
        }

        $periods = [];
        $amounts = [];

        foreach ($rows as $row) {
            foreach (self::monthsOf($row) as $month) {
                $periods[$month] = true;
            }

            $currency = (string) ($row->currency ?? '');

            if (($row->amount ?? null) !== null && $currency !== '') {
                $amounts[$currency] = BigDecimal::of($amounts[$currency] ?? '0')->plus(BigDecimal::of((string) $row->amount)->abs());
            }
        }

        ksort($amounts);

        $this->groups[] = [
            'condition' => $condition,
            'kind' => $kind,
            'said' => $said,
            'rows' => array_map(fn (object $row): array => $this->evidence(
                $condition, $kind, $said, $row, $describe === null ? [] : $describe($row),
            ), array_slice($rows, 0, $this->books->evidenceLimit)),
            'affected' => count($rows),
            'amounts' => array_map(strval(...), $amounts),
            'periods' => array_keys($periods),
        ];

        return $this;
    }

    public function isEmpty(): bool
    {
        return $this->groups === [];
    }

    /**
     * @param  array<string, mixed>  $figures
     * @param  list<array{count: ?int, en: string, ar: string}>  $unjudged
     */
    public function result(int $examined, array $figures = [], array $unjudged = []): CheckResult
    {
        // A note without a count is about the check and not about some of its records.
        $unjudged = array_values(array_filter($unjudged, static fn (array $note): bool => $note['count'] !== 0));

        if ($this->groups === []) {
            return CheckResult::clean($examined, $figures, $unjudged);
        }

        $affected = array_sum(array_column($this->groups, 'affected'));
        $periods = array_values(array_unique(array_merge(...array_column($this->groups, 'periods'))));
        sort($periods);

        // One condition in one currency has a total. Anything else would be a sum of unlike things:
        // two currencies, or one record counted under two conditions.
        $amounts = count($this->groups) === 1 ? $this->groups[0]['amounts'] : [];
        $single = count($amounts) === 1;

        return CheckResult::found(
            examined: $examined,
            affected: $affected,
            evidence: $this->examples(),
            evidenceCapped: $affected > $this->books->evidenceLimit,
            amount: $single ? (string) reset($amounts) : null,
            currency: $single ? (string) array_key_first($amounts) : null,
            figures: [
                ...$figures,
                'conditions' => array_map(static fn (array $group): array => [
                    'condition' => $group['condition'],
                    'label' => $group['said']['en'],
                    'label_ar' => $group['said']['ar'],
                    'affected' => $group['affected'],
                    'amounts' => array_map(
                        static fn (string $currency, string $amount): array => ['currency' => $currency, 'amount' => $amount],
                        array_keys($group['amounts']),
                        array_values($group['amounts']),
                    ),
                ], $this->groups),
            ],
            affectedPeriods: $periods,
            unjudged: $unjudged,
        );
    }

    /**
     * Examples taken from each condition in turn, so one with a thousand records does not push
     * the single record of another off the list.
     *
     * @return list<array<string, mixed>>
     */
    private function examples(): array
    {
        $taken = [];

        for ($place = 0; count($taken) < $this->books->evidenceLimit; $place++) {
            $more = false;

            foreach ($this->groups as $group) {
                if (! isset($group['rows'][$place])) {
                    continue;
                }

                $more = true;

                if (count($taken) < $this->books->evidenceLimit) {
                    $taken[] = $group['rows'][$place];
                }
            }

            if (! $more) {
                break;
            }
        }

        return $taken;
    }

    /**
     * @param  array{en: string, ar: string}  $said
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function evidence(string $condition, string $kind, array $said, object $row, array $more): array
    {
        $amount = $row->amount ?? null;
        $currency = (string) ($row->currency ?? '');
        $odooId = isset($row->odoo_id) ? (int) $row->odoo_id : null;
        $reference = trim((string) ($row->reference ?? ''));

        return [
            'kind' => $kind,
            'condition' => $condition,
            'reference' => $reference,
            'company_id' => $this->books->companyId,
            'date' => isset($row->on_date) ? substr((string) $row->on_date, 0, 10) : null,
            'amount' => $amount === null ? null : (string) BigDecimal::of((string) $amount)->abs(),
            'currency' => $currency === '' ? null : $currency,
            'note' => $said['en'],
            'note_ar' => $said['ar'],
            'values' => [],
            'record_id' => isset($row->record_id) ? (int) $row->record_id : null,
            'odoo_id' => $odooId,
            // Built from what Odoo calls the record and never from a local id, which changes when a
            // mirror is rebuilt. A record without one is known by its reference.
            'identity' => implode('|', [$condition, $kind, $odooId ?? $reference]),
            'months' => self::monthsOf($row),
            // Who it is with, as an identifier only. A name is looked up when somebody who may see
            // it asks, and is never copied into a finding.
            'party_odoo_id' => isset($row->party_odoo_id) ? (int) $row->party_odoo_id : null,
            'link' => null,
            ...$more,
        ];
    }

    /** @return list<string> */
    private static function monthsOf(object $row): array
    {
        if (isset($row->months)) {
            return array_values(array_filter(explode(',', (string) $row->months)));
        }

        return isset($row->on_date) ? [substr((string) $row->on_date, 0, 7)] : [];
    }
}
