<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\EntityBooks;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The books a scenario is set against, as far as this reader may see them.
 *
 * Handed in by the class above both modules, because this one may not reach the ledger. What is
 * handed in is a way to ask and not the figures: a scenario that states nothing to set against them
 * opens nobody's books.
 */
final readonly class BooksInHand
{
    /**
     * @param  CarbonImmutable  $from  the first day the figures cover
     * @param  CarbonImmutable  $to  the last
     * @param  list<int>  $inView  the companies the reader is looking at
     * @param  string  $groupCurrency  what those are shown in together
     * @param  bool  $mayCombine  whether the reader may be shown several companies as one figure
     * @param  Closure(LegalEntity): (array<string, Metric>|Metric)  $ofOne  the six figures of one company, or why there are none
     * @param  Closure(): (array<string, Metric>|Metric)  $ofAll  the same of every company in view added up
     * @param  StatedRate|null  $betweenTheTwo  the rate at which sales moved from one company to another, where their currencies differ
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public array $inView,
        public string $groupCurrency,
        public bool $mayCombine,
        public Closure $ofOne,
        public Closure $ofAll,
        public ?StatedRate $betweenTheTwo = null,
    ) {}

    /** @return list<int> the companies whose exchange rates govern this one's books */
    public function companiesOf(?LegalEntity $entity): array
    {
        $own = $entity === null ? [] : EntityBooks::verifiedCompanies($entity);

        return $own === [] ? $this->inView : $own;
    }
}
