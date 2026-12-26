<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/** How far each source has been read. Bound by whoever reads; until then {@see ReadAsFarAsItTells} answers out of what arrived. */
interface SaysHowFarItIsRead
{
    /**
     * @param  non-empty-list<int>  $companies
     * @return list<Reach> one for each source that ever told anything of this dataset, {@see Reach::nothingYet()} for one that is read and never was to its end, and none for the others
     */
    public function of(array $companies, string $dataset): array;
}
