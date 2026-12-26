<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Facts a company is told for which nobody approved who is believed. */
final class FactsWithoutAnApprovedSource extends ConnectedSources
{
    protected function about(): string
    {
        return 'no_authority';
    }

    protected function owner(): string
    {
        return 'authority';
    }

    protected function severity(): string
    {
        return Finding::LOW;
    }
}
