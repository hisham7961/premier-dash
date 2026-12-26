<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

/** Cases of matching that wait for a proof. */
final class CasesWithoutEvidence extends ConnectedSources
{
    protected function about(): string
    {
        return 'no_evidence';
    }

    protected function owner(): string
    {
        return 'match';
    }
}
