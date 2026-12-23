<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;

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
