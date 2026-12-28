<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Analytics\Support\Metric;

/** What some improvements come to under one of the five words, each counted once. */
final readonly class Worth
{
    /**
     * @param  Metric  $amount  before what they cost
     * @param  Metric  $cost  what of it is known
     * @param  Metric  $net  not known where the cost of one of them is not
     * @param  int  $many  how many have an amount under this word
     * @param  int  $costless  for how many nobody has said what they cost
     * @param  int  $moved  how many rest on a figure that says something else by now
     * @param  int  $cut  of how many a part was left out, because another one has it already
     */
    public function __construct(public Metric $amount, public Metric $cost, public Metric $net, public int $many, public int $costless, public int $moved, public int $cut) {}
}
