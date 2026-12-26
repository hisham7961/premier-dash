<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;

/** What the platforms claim beside what was sold. */
final readonly class Claimed
{
    /**
     * @param  Metric  $claimed  all claims together: more than was sold is possible and says that they overlap
     * @param  Metric  $sold  what the claimed orders come to, each once: a range where the platforms do not name their orders
     * @param  Metric  $overlap  what is claimed more than once
     * @param  array<string, Metric>  $by  the claims of each platform
     * @param  Metric  $unclaimed  what was sold and nobody claims
     */
    public function __construct(public Metric $claimed, public Metric $sold, public Metric $overlap, public array $by, public Metric $unclaimed, public bool $isOverlapKnown) {}

    /** @return array<string, mixed> */
    public function told(): array
    {
        return ['claimed' => $this->claimed, 'sold' => $this->sold, 'overlap' => $this->overlap, 'by' => $this->by, 'unclaimed' => $this->unclaimed, 'is_overlap_known' => $this->isOverlapKnown];
    }
}
