<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Matching\KnownPartners;
use App\Domain\Consolidation\Ports\CompanyRegisters;
use App\Domain\Consolidation\Reason;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Reporting\Statements\LedgerCoverage;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Domain\Support\CanonicalJson;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunCompany;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works one report out, from the companies' books to what is stated, and keeps every part of it.
 *
 * The order is that of a consolidation: each company's books in the group's currency, then the
 * verified dealings between them taken out, then the group's own entries, and beside the totals whose
 * they are. Whatever a figure lacks leaves it without a figure, and the report says what and why.
 */
final readonly class Consolidator
{
    private const AT_ONCE = 500;

    public function __construct(
        private Governing $governing,
        private CompanyFigures $figures,
        private IntercompanyDealings $dealings,
        private Eliminations $eliminations,
        private GroupEntries $entries,
        private Owners $owners,
        private Reconciliation $reconciliation,
        private CompanyRegisters $registers,
        private KnownPartners $partners,
    ) {}

    public function work(ConsolidationRun $run): void
    {
        $policy = $this->governing->policyOf($run->consolidation_policy_id);

        if ($policy === null) {
            $this->withhold($run, [Reason::of('no_policy')]);

            return;
        }

        [$from, $to] = [$run->period_from->toDateString(), $run->period_to->toDateString()];
        $groupId = (int) $run->consolidation_group_id;
        $entered = $run->isFormal() ? GroupEntries::counting($this->governing->entries($groupId, $to), $from, (string) $policy->currency_code) : collect();
        $apart = GroupEntries::inAnotherCurrency($entered, (string) $policy->currency_code);

        // Asked before the report was put in the queue as well. One may have been approved since.
        if ($apart !== []) {
            $this->withhold($run, $apart);

            return;
        }

        $members = $this->governing->structureOf($run->consolidation_structure_id)?->members
            ->keyBy(static fn (ConsolidationMember $one): int => (int) $one->company_id) ?? collect();
        $rates = new Rates(CurrencyConverter::make(), $policy, self::companies($run, $policy), $to);
        $placing = new Placing($this->governing->chartOf($run->consolidation_chart_id));
        $sheet = new Sheet;
        $worked = $about = $unreadable = [];

        foreach ($run->companies()->with('company')->get() as $row) {
            $id = (int) $row->company_id;

            if ($row->method === ConsolidationMember::EXCLUDED) {
                continue;
            }

            // What a company earned before it joined was never the group's. It is part of what was bought, in this period and in every later one.
            $joined = $members->get($id)?->joined_on?->toDateString();
            $first = $joined !== null && $joined > $from ? $joined : $from;
            $books = StatementBooks::of($row->company, $first, $to, balances: true);
            [$reasons, $read] = Coverage::books($books, LedgerCoverage::of($id), $to);
            $about[$id] = ['books' => $read, 'reasons' => $reasons];

            if ($books->problem !== null) {
                $unreadable[$id] = $reasons[0];

                continue;
            }

            $worked[$id] = $this->figures->of(new Taken(
                $id, (string) $row->method, $row->ownership === null ? null : BigDecimal::of((string) $row->ownership), BigDecimal::of((string) $row->share),
                (string) $books->currency, $first, $joined,
                array_map(static fn (array $one): array => ['ownership' => BigDecimal::of($one['ownership']), 'share' => BigDecimal::of($one['share'])] + $one, $row->coverage['stretches'] ?? []),
            ), $policy, $rates, $placing, $to);

            foreach ($worked[$id]->parts as [$place, $part]) {
                $sheet->add($place, $part);
            }
        }

        if ($worked === [] || ($run->isFormal() && $unreadable !== [])) {
            $this->withhold($run, $unreadable === [] ? [Reason::of('nothing_to_add')] : array_values($unreadable));

            return;
        }

        $inTheLines = array_map(static fn (Worked $one): Taken => $one->taken, array_filter($worked, static fn (Worked $one): bool => $one->taken->isInTheLines()));
        $this->partners->forget();
        $dealings = $this->dealings->among($groupId, $inTheLines, $from, $to);
        $out = $this->eliminations->into($sheet, $dealings, $inTheLines, $rates, $placing, $to);
        [$entries, $waits, $wrong] = GroupEntries::inForce($entered, array_keys($worked));

        if ($run->isFormal()) {
            $this->entries->into($sheet, $entries, $placing, $from);
            $this->owners->into($sheet, array_values($worked), $entries, $policy, $from);
        }

        $turned = GroupEntries::turned($entries);
        $standing = array_values(array_filter($entries, static fn (ConsolidationAdjustment $one): bool => ! in_array((int) $one->id, $turned, true)));
        $between = new EntriesBetween($standing, $placing, $from);
        $still = new StillInside($inTheLines, $rates, $placing, $between);
        $inside = $still->named($dealings->inside(), $out, $to);
        $influenced = array_map(static fn (Worked $one): Taken => $one->taken, array_diff_key($worked, $inTheLines));
        [$earned, $paidOut] = $this->dealings->fromInfluenced($groupId, $inTheLines, $influenced, $to);
        [$twice, $mayBe] = $still->earnedTwice($earned, $paidOut, $to);
        [$tooMuch, $unsure] = $still->takenTooMuch();

        foreach ([$twice, $tooMuch, $wrong, GroupEntries::onNoAccount($standing, $placing, (int) $run->group->company_id)] as $found) {
            foreach ($found as $company => $reasons) {
                $inside[$company] = [...$inside[$company] ?? [], ...$reasons];
            }
        }

        $isShared = array_filter($worked, static fn (Worked $one): bool => $one->taken->hasOutsideOwners()) !== [];
        $notes = [
            ...self::held(array_values($worked), $rates->group()),
            ...$rates->olderThanTheEnd(),
            ...$waits,
            ...array_map(static fn (int $number): array => Reason::of('entry_says_not_whose', ['number' => $number]), $isShared ? GroupEntries::ofNobody($standing) : []),
            ...array_map(static fn (array $one): array => Reason::of('taken_out_on_a_word', $one), $dealings->onAWord($sheet->matches())),
            ...array_map(static fn (array $one): array => Reason::of('paid_and_not_matched', $one), $out->notMatched),
            ...$mayBe,
            ...$between->notAboutBoth(),
            ...$unsure,
            ...count($worked) < 2 ? [] : self::unseen(array_values(array_intersect($this->partners->silent($groupId, array_keys($worked)), array_keys($inTheLines)))),
            ...$sheet->withoutCostOfSales() === [] ? [] : [Reason::of('no_cost_of_sales_there', ['companies' => implode(',', $sheet->withoutCostOfSales())])],
            ...$sheet->withExpensesOfUnknownKind() === [] ? [] : [Reason::of('expenses_of_unknown_kind_there', ['companies' => implode(',', $sheet->withExpensesOfUnknownKind())])],
            ...$sheet->has('own:goods_bought_inside') ? [Reason::of('stock_may_hold_a_profit')] : [],
        ];

        DB::transaction(function () use ($run, $sheet, $rates, $worked, $about, $unreadable, $dealings, $members, $entries, $placing, $policy, $from, $inside, $notes): void {
            $digest = $this->keep($run, $sheet, $rates);
            $reconciled = $this->reconciliation->of($run, array_values($worked), $placing);
            $covered = $this->cover($run, $worked, $about, $unreadable, $dealings, $members, $entries, $placing, $policy, $from, $inside, $notes);

            $run->forceFill([
                'state' => ConsolidationRun::COMPLETED,
                'totals' => self::stated($sheet, $run->isFormal()),
                'reconciliation' => $reconciled,
                'coverage' => $covered,
                'is_complete' => $covered['is_complete'],
                'is_reconciled' => $reconciled['is_reconciled'],
                'digest' => $digest,
                'finished_at' => now(),
            ])->save();
        });
    }

    /** @param  list<array{code: string, with: array<string, scalar|null>}>  $reasons */
    private function withhold(ConsolidationRun $run, array $reasons): void
    {
        $run->forceFill(['state' => ConsolidationRun::WITHHELD, 'withheld' => $reasons, 'finished_at' => now()])->save();
    }

    /**
     * The companies whose tables of rates may be read: those of the report, and the one the policy
     * names for all of them. Rates are the same for every reader.
     *
     * @return array<int, object>
     */
    private static function companies(ConsolidationRun $run, ConsolidationPolicy $policy): array
    {
        return DB::table('companies')
            ->whereIn('id', [...$run->companies()->pluck('company_id'), ...$policy->rate_company_id === null ? [] : [$policy->rate_company_id]])
            ->get(['id', 'currency_code', 'odoo_connection_id'])
            ->keyBy('id')
            ->all();
    }

    /** Keeps every line, every part and every rate, and answers with the digest of what is stated. */
    private function keep(ConsolidationRun $run, Sheet $sheet, Rates $rates): string
    {
        $now = now();
        $stated = [];

        foreach ($sheet->lines() as $position => ['place' => $place, 'parts' => $parts]) {
            $sides = [];

            foreach (ConsolidationRunPart::SIDES as $side) {
                $sides[$side] = Sheet::side($parts, $side);
            }

            $all = Total::of($parts);
            $columns = array_map(static fn (Total $total): ?string => $total->amount() === null ? null : (string) $total->amount(), [...$sides, 'all' => $all]);
            $stated[] = [$place->line, ...array_values($columns)];
            $line = DB::table('consolidation_run_lines')->insertGetId([
                'consolidation_run_id' => $run->id, 'position' => $position, 'section' => $place->section, 'line_key' => $place->line, 'code' => $place->code,
                'label' => $place->label, 'label_ar' => $place->labelAr,
                'companies_amount' => $columns[ConsolidationRunPart::COMPANIES], 'eliminations_amount' => $columns[ConsolidationRunPart::ELIMINATIONS],
                'adjustments_amount' => $columns[ConsolidationRunPart::ADJUSTMENTS], 'amount' => $columns['all'],
                'missing' => json_encode($all->missing, JSON_THROW_ON_ERROR), 'part_count' => count($parts), 'created_at' => $now, 'updated_at' => $now,
            ]);

            $this->keepParts($run, $line, $parts);
        }

        foreach (array_chunk($rates->used(), self::AT_ONCE) as $some) {
            DB::table('consolidation_run_rates')->insert(array_map(
                static fn (array $one): array => ['consolidation_run_id' => $run->id, 'created_at' => $now, 'updated_at' => $now] + $one, $some,
            ));
        }

        return CanonicalJson::digest(['asked' => (string) $run->asked_digest, 'lines' => $stated]);
    }

    /** @param  list<Part>  $parts */
    private function keepParts(ConsolidationRun $run, int $line, array $parts): void
    {
        $now = now();
        $written = static fn (?BigDecimal $number): ?string => $number === null ? null : (string) $number;

        foreach (array_chunk($parts, self::AT_ONCE, true) as $some) {
            $rows = [];

            foreach ($some as $position => $part) {
                $rows[] = [
                    'consolidation_run_id' => $run->id, 'consolidation_run_line_id' => $line, 'position' => $position, 'side' => $part->side, 'kind' => $part->kind,
                    'company_id' => $part->company, 'account_odoo_id' => $part->account?->accountOdooId,
                    'account_code' => ($part->account?->code ?? '') === '' ? null : $part->account->code,
                    'account_name' => ($part->account?->name ?? '') === '' ? null : mb_substr($part->account->name, 0, 255),
                    'account_type' => $part->account?->type,
                    'local_currency' => $part->currency, 'local_amount' => $written($part->local), 'basis' => $part->basis, 'rate' => $written($part->rate),
                    'share' => $written($part->share), 'amount' => $written($part->amount),
                    'missing' => json_encode($part->missing, JSON_THROW_ON_ERROR), 'steps' => json_encode($part->steps, JSON_THROW_ON_ERROR),
                    'counted_from' => $part->from, 'counted_to' => $part->to,
                    'consolidation_match_id' => $part->match, 'consolidation_adjustment_id' => $part->entry, 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            DB::table('consolidation_run_parts')->insert($rows);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private static function stated(Sheet $sheet, bool $isFormal): array
    {
        $totals = $sheet->totals();
        $kept = array_map(static fn (array $sides): array => array_map(static fn (Total $total): array => $total->kept(), $sides), $totals);

        if (! $isFormal) {
            return $kept;
        }

        foreach (['net_worth', 'result'] as $what) {
            $theirs = $sheet->line('own:outside_owners_'.$what);
            $kept['owners'][$what] = ['outside' => $theirs->kept(), 'group' => $totals[$what]['all']->minus($theirs)->kept()];
        }

        return $kept;
    }

    /**
     * @param  array<int, Worked>  $worked
     * @param  array<int, array<string, mixed>>  $about
     * @param  array<int, array{code: string, with: array<string, scalar|null>}>  $unreadable
     * @param  Collection<int, ConsolidationMember>  $members
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @param  array<int, list<array{code: string, with: array<string, scalar|null>}>>  $inside  what is still between companies of the group, by company
     * @param  list<array{code: string, with: array<string, scalar|null>}>  $notes  what is found out while it was worked out
     * @return array<string, mixed>
     */
    private function cover(
        ConsolidationRun $run, array $worked, array $about, array $unreadable, Dealings $dealings, Collection $members, iterable $entries, Placing $placing, ConsolidationPolicy $policy, string $from, array $inside, array $notes,
    ): array {
        $rows = $run->companies()->get();
        $ends = $this->registers->yearEnds($rows->pluck('company_id')->map(intval(...))->all(), $run->period_to->toDateString());
        $isComplete = true;
        $count = $placed = 0;

        foreach ($rows as $row) {
            /** @var ConsolidationRunCompany $row */
            $id = (int) $row->company_id;
            $kept = (array) $row->coverage + ['year_end' => $ends[$id] ?? null];
            $one = $worked[$id] ?? null;

            if (isset($unreadable[$id])) {
                $row->forceFill(['method' => ConsolidationMember::EXCLUDED, 'share' => '0']);
                $kept += ['left_out' => $unreadable[$id], ...$about[$id]];
            } elseif ($one !== null) {
                $of = $dealings->companies[$id] ?? ['verified' => 0, 'waiting' => 0, 'changed' => 0, 'left_in' => 0, 'may_be' => 0];
                $member = $members->get($id);
                $kept += [
                    'counted_from' => $one->taken->from, 'books' => $about[$id]['books'], 'accounts' => $one->accounts, 'dealings' => $of,
                    'reasons' => [
                        ...$about[$id]['reasons'], ...Coverage::figures($one, $of), ...$inside[$id] ?? [],
                        ...$run->isFormal() && $member !== null ? Coverage::investment($member, $entries) : [],
                    ],
                ];
                $count += $one->accounts['count'];
                $placed += $one->accounts['placed'];
            } elseif (($kept['left_out']['code'] ?? null) === 'left_the_group' && (string) ($kept['left_out']['with']['on'] ?? '') >= $from) {
                // Its result up to that day was the group's, and a company that is not there has no books here.
                $kept['reasons'] = [Reason::of('result_until_it_left', $kept['left_out']['with'])];
            }

            $kept += ['reasons' => []];
            // What is wrong about a company that is not there, such as an entry that goes on naming it.
            $kept['reasons'] = [...self::overTime($id, $kept), ...$kept['reasons'], ...$one === null ? $inside[$id] ?? [] : []];
            $isComplete = $isComplete && $kept['reasons'] === [];
            $row->forceFill([
                'coverage' => $kept, 'currency_code' => $one?->taken->currency, 'books_read_at' => $about[$id]['books']['read_at'] ?? null, 'is_complete' => $kept['reasons'] === [],
            ])->save();
        }

        $known = array_unique(array_filter($ends));

        return [
            'is_complete' => $isComplete,
            'accounts' => ['count' => $count, 'placed' => $placed, 'by' => $placing->hasAccounts() ? 'accounts' : 'types'],
            'pairs' => count($dealings->standing),
            'notes' => array_values(array_filter([
                $placing->hasAccounts() ? null : Reason::of('by_types_and_not_accounts'),
                count($known) > 1 && $policy->period_alignment === ConsolidationPolicy::SAME_DATES ? Reason::of('years_end_apart') : null,
                ...$notes,
                $run->isFormal() ? null : Reason::of('it_is_no_consolidation'),
            ])),
        ];
    }

    /**
     * Days of the period on which a company was held in another way than the report takes it in, or on
     * which nobody had said how. That it left within the period is said with the day it left.
     *
     * @param  array<string, mixed>  $kept  what is known of the company, with what the versions of the structure say
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    private static function overTime(int $company, array $kept): array
    {
        $changed = $kept['changed_on'] ?? null;
        $left = ($kept['left_out']['code'] ?? null) === 'left_the_group' ? $kept['left_out']['with']['on'] ?? null : null;

        return [
            ...$changed === null || $changed === $left ? [] : [Reason::of('taken_in_otherwise_before', ['company' => $company, 'on' => $changed])],
            ...isset($kept['not_said_before']) ? [Reason::of('no_structure_before', ['company' => $company, 'on' => $kept['not_said_before']])] : [],
        ];
    }

    /**
     * What to know about how the companies were held: a share that changed on the way, and what a
     * company brought with it when it joined.
     *
     * @param  list<Worked>  $companies
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    private static function held(array $companies, string $currency): array
    {
        $notes = [];
        $plain = static fn (?BigDecimal $share): string => (string) ($share ?? BigDecimal::of(100))->strippedOfTrailingZeros();

        foreach ($companies as $worked) {
            $taken = $worked->taken;

            foreach (array_slice($taken->stretches, 1) as $at => $one) {
                $notes[] = Reason::of('share_changed', ['company' => $taken->company, 'before' => $plain($taken->stretches[$at]['ownership']), 'share' => $plain($one['ownership']), 'on' => $one['from']]);
            }

            if ($taken->joined !== null && $taken->currency !== $currency) {
                $notes[] = Reason::of('bought_at_the_rate_of_the_day', ['company' => $taken->company, 'on' => $taken->joined]);
            }
        }

        return $notes;
    }

    /**
     * What no check here can find, said beside every report of several companies: an entry that names no
     * contact, and dealings of a company none of whose contacts was recognised.
     *
     * @param  list<int>  $silent
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    private static function unseen(array $silent): array
    {
        return [
            Reason::of('entries_are_found_by_their_contact'),
            ...$silent === [] ? [] : [Reason::of('no_contact_recognised', ['companies' => implode(',', $silent)])],
        ];
    }
}
