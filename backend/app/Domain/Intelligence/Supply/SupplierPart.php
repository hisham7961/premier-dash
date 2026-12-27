<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use App\Domain\Analytics\Support\Metric;

/** One part of the score of a supplier: how many of its cases went well, out of how many. */
final readonly class SupplierPart
{
    /** @param  ?Metric  $of  out of a hundred; null where there were too few cases, or nobody tells of it */
    public function __construct(public string $key, public int $cases, public ?Metric $of, public int $weight) {}
}
