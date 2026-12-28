<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Reorder\LeadTime;
use App\Domain\Intelligence\Supply\SupplierPart;

/** One supplier over the orders that were looked at. */
final readonly class Supplier
{
    /**
     * @param  ?int  $thing  its number among the things of the company, where a link names it
     * @param  Metric  $worth  what was ordered from it, in the currency asked for
     * @param  array<string, array{cases: int, good: string, all: string}>  $told  by part of the score
     * @param  array{score: Metric, parts: array<string, SupplierPart>, weighs: int}  $score
     * @param  ?int  $version  of the weights the company approved; null is that the usual ones stand
     * @param  list<int>  $days  from the order to the day all of it was here, by the day of the order
     * @param  list<array{article: string, name: string, was: string, is: string, currency: string, percent: string, on: string}>  $prices  what the last order changed in price
     */
    public function __construct(
        public int $company, public string $key, public string $name, public ?int $thing, public int $orders, public int $open, public int $late, public Metric $worth, public array $told, public array $score, public ?int $version,
        public array $days, public ?LeadTime $lead, public ?int $termsDays, public string $missing, public string $refused, public array $prices,
    ) {}
}
