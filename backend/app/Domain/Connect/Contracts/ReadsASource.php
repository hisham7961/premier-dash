<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Models\ConnectSource;
use Generator;

/** Reads a dataset of a source by its manifest, page by page. Answered by `wire`; the player of invented answers answers it the same way. */
interface ReadsASource
{
    /**
     * @return Generator<int, Page>
     *
     * @throws Refused
     */
    public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator;
}
