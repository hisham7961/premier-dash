<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;

/**
 * What a report of harm or a recall says to everybody who may open it: which product, where, when,
 * which batches and how serious.
 *
 * A sentence of a letter rests on this and never on what the report keeps about a person.
 */
final class ProductCaseInTheOpen
{
    /**
     * The case with everything it says read in one go.
     *
     * @template T of ProductAdverseEvent|ProductRecall
     *
     * @param  T  $case
     * @return T
     */
    public static function read(ProductAdverseEvent|ProductRecall $case): ProductAdverseEvent|ProductRecall
    {
        return $case->loadMissing($case instanceof ProductRecall
            ? ['product', 'legalEntity', 'markets.jurisdiction', 'batches', 'event']
            : ['product', 'legalEntity', 'jurisdiction', 'recalls.legalEntity']);
    }

    /** @return list<string> */
    public static function saidOf(ProductAdverseEvent|ProductRecall $case): array
    {
        self::read($case);
        $said = [$case->reference, $case->product?->name, $case->product?->default_code];

        if ($case instanceof ProductAdverseEvent) {
            array_push($said, $case->reported_on->toDateString(), $case->occurred_on?->toDateString(), $case->batch,
                $case->jurisdiction?->name, $case->jurisdiction?->name_ar);

            foreach (self::recallsFrom($case) as $recall) {
                array_push($said, $recall->reference, self::openedOn($recall));
            }

            return array_values(array_filter($said));
        }

        array_push($said, self::openedOn($case), $case->title, $case->reason, $case->event?->reference, $case->event?->reported_on->toDateString());

        foreach ($case->markets as $market) {
            array_push($said, $market->jurisdiction?->name, $market->jurisdiction?->name_ar);
        }

        return array_values(array_filter([...$said, ...$case->batches->pluck('batch')]));
    }

    /** @return list<ProductRecall> what was done because of a report, less what was found not to be needed */
    public static function recallsFrom(ProductAdverseEvent $report): array
    {
        return $report->recalls->where('state', '!=', ProductSafetyVocabulary::RECALL_NOT_NEEDED)->sortBy('id')->values()->all();
    }

    /** The day a case was opened, where the business is. */
    public static function openedOn(ProductRecall $recall): string
    {
        return BusinessTime::dayOf($recall->opened_at->toImmutable(), (new EntityClock)->zoneOf($recall->legalEntity)['zone']);
    }
}
