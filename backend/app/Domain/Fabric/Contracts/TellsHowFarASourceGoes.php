<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/**
 * What a page, a figure and the center of trust ask before they say anything about days: how far a source was read
 * whole, how late it is and what is missing. Only for the companies in scope; what is not in it is not there.
 */
interface TellsHowFarASourceGoes
{
    public function of(int $source, string $dataset): Covered;

    /**
     * Every source of these companies that is read for the dataset, or for any where none is named.
     *
     * @param  list<int>  $companies
     * @return list<Covered>
     */
    public function among(array $companies, ?string $dataset = null): array;
}
