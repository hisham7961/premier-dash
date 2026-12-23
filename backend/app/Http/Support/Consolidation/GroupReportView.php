<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Domain\Consolidation\Working\Part;
use App\Domain\Consolidation\Working\Sections;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunCompany;
use App\Models\ConsolidationRunLine;
use App\Models\ConsolidationRunPart;
use App\Models\ConsolidationRunRate;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One report as it was worked out: what is stated, whether it adds up, what is missing from it, and
 * what it was worked out by.
 *
 * Everything comes from what was stored. Nothing is worked out again here, so a report reads the same
 * for as long as it is kept, whatever changed in Odoo or in the group since.
 */
final readonly class GroupReportView
{
    public const WITH = ['requester:id,name,deleted_at', 'group'];

    public function __construct(private Governing $governing) {}

    /** @return array<string, mixed> one line of a list */
    public static function short(ConsolidationRun $run): array
    {
        return [
            'id' => (int) $run->id,
            'kind' => GroupWords::one('kind', $run->kind),
            'reach' => GroupWords::one('reach', $run->reach),
            'period' => ['from' => $run->period_from->toDateString(), 'to' => $run->period_to->toDateString()],
            'currency' => $run->currency_code,
            'state' => GroupWords::one('state', $run->state),
            'is_over' => $run->isOver(),
            'is_complete' => $run->is_complete,
            'is_reconciled' => $run->is_reconciled,
            'asked_by' => $run->requester?->name,
            'asked_at' => $run->created_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function whole(ConsolidationRun $run): array
    {
        $run->loadMissing([...self::WITH, 'companies', 'lines', 'rates']);
        $reasons = ReasonsInWords::among(...self::reasonsIn($run));
        $figures = new Figures($reasons);
        $companies = CompaniesNamed::of($run->companies->pluck('company_id'));
        $currency = $run->currency_code;

        return self::short($run) + [
            'group' => ['id' => (int) $run->consolidation_group_id, 'name' => $run->group->name('en'), 'name_ar' => $run->group->name('ar')],
            'chosen' => self::chosen($run, $companies),
            // As they were sent, so that the same can be asked again.
            'chosen_ids' => array_map(intval(...), $run->reach_ids ?? []),
            'failure' => GroupWords::one('failure', $run->failure),
            'withheld' => $reasons->of($run->withheld ?? []),
            'rests_on' => $this->restsOn($run),
            'totals' => $run->totals === null ? null : self::totals($run, $figures),
            'owners' => isset($run->totals['owners']) ? array_map(
                static fn (array $of): array => array_map(static fn (array $kept) => $figures->kept($kept, $currency), $of), $run->totals['owners'],
            ) : null,
            'lines' => $run->lines->map(static fn (ConsolidationRunLine $line): array => self::line($line, $figures, $currency))->values()->all(),
            'reconciliation' => $run->reconciliation === null ? null : self::reconciliation($run, $figures, $reasons, $companies),
            'coverage' => $run->coverage === null ? null : [
                'is_complete' => (bool) $run->coverage['is_complete'],
                'accounts' => $run->coverage['accounts'],
                'pairs' => $run->coverage['pairs'],
                'notes' => $reasons->of($run->coverage['notes']),
            ],
            'companies' => $run->companies->map(static fn (ConsolidationRunCompany $one): array => self::company($one, $figures, $reasons, $companies))->values()->all(),
            'rates' => $run->rates->map(static fn (ConsolidationRunRate $one): array => [
                'company' => $companies[(int) $one->company_id] ?? null,
                'from' => $one->from_currency, 'to' => $one->to_currency,
                'basis' => GroupWords::one('basis', $one->basis), 'period' => $one->period, 'days' => (int) $one->days,
                'rate' => $one->rate === null ? null : (string) BigDecimal::of((string) $one->rate)->strippedOfTrailingZeros(),
                'missing_on' => $one->missing_on?->toDateString(),
                // The day it was given on, where that is not the day it is used for. For an average, the earliest of them.
                'given_on' => $one->given_on?->toDateString(),
            ])->values()->all(),
            'digest' => $run->digest,
        ];
    }

    /** @return array<string, mixed> */
    public static function line(ConsolidationRunLine $line, Figures $figures, ?string $currency): array
    {
        $column = static fn (?string $amount) => $figures->of($amount, $currency, $line->missing);

        return [
            'id' => (int) $line->id,
            'section' => GroupWords::one('section', $line->section),
            'code' => $line->code,
            'label' => $line->label,
            'label_ar' => $line->label_ar,
            'companies' => $column($line->companies_amount),
            'eliminations' => $column($line->eliminations_amount),
            'adjustments' => $column($line->adjustments_amount),
            'amount' => $column($line->amount),
            'part_count' => (int) $line->part_count,
        ];
    }

    /**
     * One part of a line, down to what can be opened behind it.
     *
     * @param  array<int, array<string, mixed>>  $companies
     * @return array<string, mixed>
     */
    public static function part(ConsolidationRunPart $part, Figures $figures, array $companies, ?string $currency): array
    {
        $plain = static fn (mixed $number): ?string => $number === null ? null : (string) BigDecimal::of((string) $number)->strippedOfTrailingZeros();

        return [
            'id' => (int) $part->id,
            'side' => GroupWords::one('side', $part->side),
            'kind' => GroupWords::one('part', $part->kind),
            'company' => $companies[(int) $part->company_id] ?? null,
            'account' => $part->account_odoo_id === null ? null : [
                'code' => $part->account_code, 'name' => $part->account_name,
                'type' => $part->account_type === null ? null : ['code' => $part->account_type, 'en' => ChartDesk::typeNamed($part->account_type, 'en'), 'ar' => ChartDesk::typeNamed($part->account_type, 'ar')],
            ],
            'local' => $part->local_amount === null ? null : $figures->of($part->local_amount, $part->local_currency),
            'basis' => GroupWords::one('basis', $part->basis),
            'rate' => $plain($part->rate),
            'share' => $plain($part->share),
            // Of which days it is: from the first there is where `from` is null. Not on record for older reports.
            'days' => $part->counted_to === null ? null : ['from' => $part->counted_from?->toDateString(), 'to' => $part->counted_to->toDateString()],
            'amount' => $figures->of($part->amount, $currency, $part->missing),
            'steps' => array_map(static fn (array $step): array => [
                'period' => $step['period'] ?? null,
                'of' => GroupWords::one('step', $step['of'] ?? null),
                'rate' => $step['rate'] ?? null,
                'local' => $figures->of($step['local'], $part->local_currency),
                'at_closing' => array_key_exists('at_closing', $step) ? $figures->of($step['at_closing'], $currency, $part->missing) : null,
                'as_taken' => array_key_exists('as_taken', $step) ? $figures->of($step['as_taken'], $currency, $part->missing) : null,
                'amount' => $figures->of($step['amount'], $currency, $part->missing),
            ], $part->steps),
            // What can be opened behind it: the entries of the account, the two documents, or the entry of the group.
            'has_entries' => self::hasEntries($part),
            'match_id' => $part->consolidation_match_id === null ? null : (int) $part->consolidation_match_id,
            'entry_id' => $part->consolidation_adjustment_id === null ? null : (int) $part->consolidation_adjustment_id,
        ];
    }

    /** Whether the amount is what one account of one company comes to. Behind any other part stands a match, an entry or a sum. */
    public static function hasEntries(ConsolidationRunPart $part): bool
    {
        return in_array($part->kind, [Part::ACCOUNT, Part::EARLIER, Part::NET_WORTH], true) && $part->company_id !== null && $part->account_odoo_id !== null;
    }

    /**
     * The days whose entries make a part. Where it does not say so itself, a result is of the days its
     * company is counted for, what was earned before them ends on the day before, and a balance is of
     * everything up to the end.
     *
     * @return array{0: string|null, 1: string}
     */
    public static function daysOf(ConsolidationRunPart $part, string $section, ConsolidationRun $run, ConsolidationRunCompany $of): array
    {
        $first = (string) ($of->coverage['counted_from'] ?? $run->period_from->toDateString());

        return match (true) {
            $part->counted_to !== null => [$part->counted_from?->toDateString(), $part->counted_to->toDateString()],
            $part->kind === Part::EARLIER => [null, CarbonImmutable::parse($first)->subDay()->toDateString()],
            default => [in_array($section, Sections::OF_THE_PERIOD, true) ? $first : null, $run->period_to->toDateString()],
        };
    }

    /** @return list<list<array{code: string, with: array<string, scalar|null>}>> every reason anywhere in the answer */
    private static function reasonsIn(ConsolidationRun $run): array
    {
        $lists = [$run->withheld ?? [], $run->coverage['notes'] ?? [], ...$run->lines->pluck('missing')->all()];

        foreach ($run->companies as $one) {
            $lists[] = $one->coverage['reasons'] ?? [];
            $lists[] = isset($one->coverage['left_out']) ? [$one->coverage['left_out']] : [];
        }

        foreach ([...$run->reconciliation['measures'] ?? [], ...isset($run->reconciliation['balance']) ? [$run->reconciliation['balance']] : []] as $one) {
            $lists[] = $one['missing'];
        }

        return $lists;
    }

    /**
     * What was picked out, by name: companies, or Odoo accounts.
     *
     * @param  array<int, array<string, mixed>>  $companies
     * @return list<string>
     */
    private static function chosen(ConsolidationRun $run, array $companies): array
    {
        return match ($run->reach) {
            ConsolidationRun::ONE_COMPANY, ConsolidationRun::COMPANIES => array_values(array_filter(array_map(
                static fn (int $id): ?string => $companies[$id]['name'] ?? null, array_map(intval(...), $run->reach_ids ?? []),
            ))),
            ConsolidationRun::ONE_ACCOUNT, ConsolidationRun::ACCOUNTS => OdooConnection::query()->whereIn('id', $run->reach_ids ?? [])->orderBy('id')->pluck('name')->all(),
            default => [],
        };
    }

    /** The versions a report was worked out by, however many came after them. @return array<string, mixed> */
    private function restsOn(ConsolidationRun $run): array
    {
        $policy = $this->governing->policyOf($run->consolidation_policy_id);
        $version = static function (?Model $paper): ?array {
            $paper?->loadMissing('decider:id,name,deleted_at');

            return $paper === null ? null : [
                'id' => (int) $paper->id, 'version' => (int) $paper->version, 'effective_from' => $paper->effective_from->toDateString(),
                'approved_by' => $paper->decider?->name, 'approved_at' => $paper->decided_at?->toIso8601String(),
            ];
        };

        return [
            'structure' => $version($this->governing->structureOf($run->consolidation_structure_id)),
            'policy' => $policy instanceof ConsolidationPolicy ? $version($policy) + PaperView::policy($policy) : null,
            'chart' => $version($this->governing->chartOf($run->consolidation_chart_id)),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function totals(ConsolidationRun $run, Figures $figures): array
    {
        $totals = array_diff_key($run->totals, ['owners' => 1]);

        // In the order of a balance sheet and then of a result, which is not the order JSON keeps them in.
        return array_values(array_map(
            static fn (string $what): array => ['what' => GroupWords::one('measure', $what)] + array_map(static fn (array $kept) => $figures->kept($kept, $run->currency_code), $totals[$what]),
            array_values(array_filter(['assets', 'liabilities', 'equity', 'net_worth', 'income', 'gross_profit', 'expenses', 'result'], static fn (string $what): bool => isset($totals[$what]))),
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $companies
     * @return array<string, mixed>
     */
    private static function reconciliation(ConsolidationRun $run, Figures $figures, ReasonsInWords $reasons, array $companies): array
    {
        $found = $run->reconciliation;
        $currency = $run->currency_code;
        $stated = static fn (array $of, array $keys): array => array_combine($keys, array_map(static fn (string $key) => $figures->of($of[$key], $currency, $of['missing']), $keys));
        $settled = static fn (array $of): array => ['state' => GroupWords::one('check', $of['state']), 'reasons' => $reasons->of($of['missing'])];

        return [
            'is_reconciled' => (bool) $found['is_reconciled'],
            'measures' => array_map(static fn (array $one): array => ['measure' => GroupWords::one('measure', $one['measure'])]
                + $stated($one, ['companies', 'translation', 'eliminations', 'adjustments', 'consolidated', 'difference']) + $settled($one), $found['measures']),
            'balance' => $stated($found['balance'], ['assets', 'liabilities', 'net_worth', 'difference']) + $settled($found['balance']),
            'lines' => ['checked' => $found['lines']['checked'], 'off' => $found['lines']['off'], 'state' => GroupWords::one('check', $found['lines']['state'])],
            'companies' => array_map(static fn (array $one): array => [
                'company' => $companies[(int) $one['company']] ?? null,
                'books_out_by' => $figures->of($one['books_out_by'], $one['currency']),
                'moved_since' => array_map(static fn (string $measure, string $by): array => [
                    'measure' => GroupWords::one('measure', $measure), 'by' => $figures->of($by, $one['currency']),
                ], array_keys($one['moved_since']), array_values($one['moved_since'])),
                'state' => GroupWords::one('check', $one['state']),
            ], $found['companies']),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $companies
     * @return array<string, mixed>
     */
    private static function company(ConsolidationRunCompany $one, Figures $figures, ReasonsInWords $reasons, array $companies): array
    {
        $about = $one->coverage ?? [];
        $accounts = $about['accounts'] ?? null;
        $listed = static fn (array $rows): array => array_map(static fn (array $row): array => [
            'code' => $row['code'], 'name' => $row['name'],
            'type' => $row['type'] === null ? null : ['code' => $row['type'], 'en' => ChartDesk::typeNamed($row['type'], 'en'), 'ar' => ChartDesk::typeNamed($row['type'], 'ar')],
            'amount' => $figures->of($row['amount'], $row['currency']),
        ], $rows);

        return [
            'company' => $companies[(int) $one->company_id] ?? null,
            'currency' => $one->currency_code,
            'method' => GroupWords::one('method', $one->method),
            'ownership' => $one->ownership === null ? null : (string) BigDecimal::of((string) $one->ownership)->strippedOfTrailingZeros(),
            'share' => (string) BigDecimal::of((string) $one->share)->strippedOfTrailingZeros(),
            'counts' => $one->method !== ConsolidationMember::EXCLUDED,
            'left_out' => isset($about['left_out']) ? $reasons->of([$about['left_out']])[0] : null,
            'counted_from' => $about['counted_from'] ?? null,
            'year_end' => $about['year_end'] ?? null,
            'books_read_at' => $one->books_read_at?->toIso8601String(),
            'books_held_from' => $about['books']['held_from'] ?? null,
            'is_complete' => $one->is_complete,
            'accounts' => $accounts === null ? null : [
                'count' => $accounts['count'], 'placed' => $accounts['placed'],
                'not_placed' => $listed($accounts['not_placed']), 'without_a_type' => $listed($accounts['without_a_type']), 'beside' => $listed($accounts['beside']),
            ],
            'dealings' => $about['dealings'] ?? null,
            'reasons' => $reasons->of($about['reasons'] ?? []),
        ];
    }
}
