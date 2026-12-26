<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** A source that was found and given to no company: what it tells is in no figure. */
final class SourcesWithoutACompany extends ConnectedSources
{
    protected function about(): string
    {
        return 'no_company';
    }

    protected function owner(): string
    {
        return 'assign';
    }

    protected function severity(): string
    {
        return Finding::LOW;
    }
}
