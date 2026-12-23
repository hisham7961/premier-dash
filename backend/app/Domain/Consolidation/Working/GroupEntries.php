<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The approved entries of the group, in a report whose last day they come before.
 *
 * What an entry says of a balance goes on standing. What it says of a result is of the period its day
 * is in, and of the net worth of every later one.
 */
final class GroupEntries
{
    /** @param  iterable<ConsolidationAdjustment>  $entries  approved, and in force by the last day */
    public function into(Sheet $sheet, iterable $entries, Placing $placing, string $from): void
    {
        foreach ($entries as $entry) {
            foreach ($entry->lines as $line) {
                [$place, $amount] = self::stated($line, $placing, $entry->effective_on->toDateString() >= $from);

                $sheet->add($place, new Part(
                    ConsolidationRunPart::ADJUSTMENTS, Part::ENTRY, $line->company_id === null ? null : (int) $line->company_id,
                    currency: (string) $entry->currency_code, local: $amount, rate: BigDecimal::one(), amount: $amount, entry: (int) $entry->id,
                ));
            }
        }
    }

    /**
     * The entries that count in a report of these companies.
     *
     * One is about the companies whose equity it names, and where it names no equity about every company
     * on it. While none of them is in the report there are no books for it to put right, so it waits, and
     * what reverses it waits with it. Where only some of them are there it counts, and the report says so.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @param  list<int>  $companyIds  the companies whose books are in the report
     * @return array{0: list<ConsolidationAdjustment>, 1: list<array{code: string, with: array<string, scalar|null>}>, 2: array<int, list<array{code: string, with: array<string, scalar|null>}>>} the entries, which were left out, and what is wrong by company
     */
    public static function inForce(iterable $entries, array $companyIds): array
    {
        $turned = self::turned($entries);
        $in = $left = $wrong = [];

        foreach ($entries as $entry) {
            $isTurned = in_array((int) $entry->id, $turned, true);
            $named = self::companiesOn($entry->lines);
            $about = self::companiesOn($entry->lines->where('account_class', ConsolidationAccount::EQUITY)) ?: $named;
            $there = array_values(array_intersect($about, $companyIds));

            if ($about !== [] && $there === []) {
                $left = $isTurned ? $left : [...$left, Reason::of('entry_left_out', ['number' => (int) $entry->number, 'company' => $about[0]])];

                continue;
            }

            $in[] = $entry;

            foreach ($isTurned ? [] : array_diff($named, $companyIds) as $company) {
                $wrong[$there[0]][] = Reason::of('entry_names_one_that_is_not_there', ['number' => (int) $entry->number, 'company' => $company]);
            }
        }

        return [$in, $left, $wrong];
    }

    /**
     * The entries that were reversed and the ones that reverse them. Together they do nothing.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @return list<int>
     */
    public static function turned(iterable $entries): array
    {
        $turned = [];

        foreach ($entries as $entry) {
            if ($entry->reverses_id !== null) {
                array_push($turned, (int) $entry->id, (int) $entry->reverses_id);
            }
        }

        return $turned;
    }

    /**
     * @param  Collection<int, ConsolidationAdjustmentLine>  $lines
     * @return list<int>
     */
    private static function companiesOn(Collection $lines): array
    {
        return $lines->pluck('company_id')->filter()->map(intval(...))->unique()->values()->all();
    }

    /**
     * What the entries that name a company do to its net worth and its result, for whoever shares in
     * it. Not what was paid for the company, which is the group's own affair.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @return array{net_worth: list<array{0: int, 1: BigDecimal}>, result: list<array{0: int, 1: BigDecimal}>} each with the entry it is of
     */
    public static function about(iterable $entries, int $company, string $from): array
    {
        $found = ['net_worth' => [], 'result' => []];

        foreach ($entries as $entry) {
            if ($entry->kind === ConsolidationAdjustment::INVESTMENT) {
                continue;
            }

            foreach ($entry->lines as $line) {
                if ((int) $line->company_id !== $company) {
                    continue;
                }

                $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

                if (in_array($line->account_class, ConsolidationAccount::BALANCES, true)) {
                    $found['net_worth'][] = [(int) $entry->id, $net];
                } elseif (in_array($line->account_class, ConsolidationAccount::FLOWS, true) && $entry->effective_on->toDateString() >= $from) {
                    $found['result'][] = [(int) $entry->id, $net->negated()];
                }
            }
        }

        return $found;
    }

    /** @return array{0: Place, 1: BigDecimal} */
    private static function stated(ConsolidationAdjustmentLine $line, Placing $placing, bool $isOfThePeriod): array
    {
        $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

        if (! $isOfThePeriod && in_array($line->account_class, ConsolidationAccount::FLOWS, true)) {
            return [Placing::own('earlier_results', ConsolidationAccount::EQUITY), $net->negated()];
        }

        $place = $placing->ofCode((string) $line->account_code, (string) $line->account_class);

        return [$place, $net->multipliedBy($place->sign())];
    }
}
