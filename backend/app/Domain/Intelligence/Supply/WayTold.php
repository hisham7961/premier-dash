<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Economics\Part;
use App\Domain\Money\Money;

/** What a consignment comes to, and of each of its articles. */
final readonly class WayTold
{
    /**
     * @param  Metric  $goods  what was paid to the suppliers
     * @param  Metric  $added  every cost of the way that stays with the company
     * @param  Metric  $landed  both together
     * @param  Metric  $outsideTheBooks  of the costs, what the value of the stock in the books does not hold yet
     * @param  Metric  $comesBack  tax that is given back: no cost, and in none of the others
     * @param  array<string, array{landed: Metric, each: Metric, each_arrived: ?Metric, parts: list<Part>}>  $lines
     * @param  list<array{cost: WayCost, why: string, why_ar: string}>  $undivided  in the whole and in no article
     * @param  array<string, Money>  $bills  what counts of every bill, by its key
     * @param  array<string, Money>  $values  what was paid for every article, by its key
     * @param  list<WayCost>  $open  taxes of which nobody said whether they come back, and bills without a rate: in nothing
     */
    public function __construct(public Metric $goods, public Metric $added, public Metric $landed, public Metric $outsideTheBooks, public Metric $comesBack, public array $lines, public array $undivided, public array $open, public array $bills = [], public array $values = []) {}
}
