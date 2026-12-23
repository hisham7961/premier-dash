<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;

/**
 * Whose the net worth and the result are: the group's, or the outside owners of a company in it.
 *
 * Their part is their share of the company's own net worth and result, with the group's entries about
 * that company and without what the group paid for it. It is stated beside the totals, which hold all
 * of the company either way.
 */
final class Owners
{
    /**
     * @param  list<Worked>  $companies
     * @param  iterable<ConsolidationAdjustment>  $entries
     */
    public function into(Sheet $sheet, array $companies, iterable $entries, ConsolidationPolicy $policy, string $from): void
    {
        foreach ($companies as $worked) {
            if (! $worked->taken->hasOutsideOwners()) {
                continue;
            }

            $theirs = BigDecimal::of(100)->minus($worked->taken->ownership ?? 100);
            $about = GroupEntries::about($entries, $worked->taken->company, $from);

            foreach (['net_worth' => 0, 'result' => 1] as $what => $rank) {
                $place = new Place(
                    'own:outside_owners_'.$what, Sections::OWNERS, null, null,
                    (string) __('consolidation.lines.outside_owners_'.$what, [], 'en'), (string) __('consolidation.lines.outside_owners_'.$what, [], 'ar'), $rank, true,
                );
                $total = $worked->whole[$what];
                $isWorth = $what === 'net_worth';
                $sheet->add($place, new Part(
                    ConsolidationRunPart::COMPANIES, Part::MINORITY, $worked->taken->company, null, $worked->taken->currency,
                    $isWorth ? $worked->own['assets']->minus($worked->own['liabilities']) : $worked->own['result'],
                    $worked->closing->basis === null ? null : ($isWorth ? ConsolidationPolicy::CLOSING : (string) $policy->flows_rate),
                    $isWorth ? $worked->closing->value : null, $theirs, $total->times(Taken::ofHundred($theirs))->amount(), $total->missing,
                ));

                foreach ($about[$what] as [$entry, $net]) {
                    $sheet->add($place, new Part(
                        ConsolidationRunPart::ADJUSTMENTS, Part::MINORITY, $worked->taken->company, local: $net, rate: BigDecimal::one(), share: $theirs,
                        amount: $net->multipliedBy(Taken::ofHundred($theirs)), entry: $entry,
                    ));
                }
            }
        }
    }
}
