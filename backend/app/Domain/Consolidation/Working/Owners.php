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

            $taken = $worked->taken;
            $isForeign = $worked->closing->basis !== null;
            $theirs = static fn (?BigDecimal $ownership): BigDecimal => BigDecimal::of(100)->minus($ownership ?? 100);
            $end = $theirs($taken->ownership);
            $about = GroupEntries::about($entries, $taken->company, $from);

            // The net worth at the end by the share of the end, and what was earned by the share of the days it was earned on.
            $parts = ['net_worth' => [new Part(
                ConsolidationRunPart::COMPANIES, Part::MINORITY, $taken->company, null, $taken->currency, $worked->own['assets']->minus($worked->own['liabilities']),
                $isForeign ? ConsolidationPolicy::CLOSING : null, $worked->closing->value, $end, $worked->worth->times(Taken::ofHundred($end))->amount(), $worked->worth->missing,
            )], 'result' => []];

            foreach ($worked->results as $one) {
                $share = $theirs($one['ownership']);
                $parts['result'][] = new Part(
                    ConsolidationRunPart::COMPANIES, Part::MINORITY, $taken->company, null, $taken->currency, $one['local'], $isForeign ? (string) $policy->flows_rate : null, null,
                    $share, $one['total']->times(Taken::ofHundred($share))->amount(), $one['total']->missing, from: $one['from'], to: $one['to'],
                );
            }

            foreach ($about as $what => $changes) {
                foreach ($changes as [$entry, $net, $on]) {
                    $share = $what === 'net_worth' ? $end : $theirs($taken->ownershipOn($on));
                    $parts[$what][] = new Part(
                        ConsolidationRunPart::ADJUSTMENTS, Part::MINORITY, $taken->company, local: $net, rate: BigDecimal::one(), share: $share,
                        amount: $net->multipliedBy(Taken::ofHundred($share)), entry: $entry,
                    );
                }
            }

            foreach (['net_worth', 'result'] as $rank => $what) {
                $place = new Place(
                    'own:outside_owners_'.$what, Sections::OWNERS, null, null,
                    (string) __('consolidation.lines.outside_owners_'.$what, [], 'en'), (string) __('consolidation.lines.outside_owners_'.$what, [], 'ar'), $rank, true,
                );

                // Nobody else had any of it on some days, or has any at the end.
                foreach (array_filter($parts[$what], static fn (Part $part): bool => $part->share?->isPositive() === true) as $part) {
                    $sheet->add($place, $part);
                }
            }
        }
    }
}
