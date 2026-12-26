<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Missing;

use App\Domain\Fabric\Contracts\Agreement;
use App\Domain\Fabric\Contracts\SaysWhatAgrees;
use App\Domain\Fabric\Contracts\Span;

/** Nobody ties one thing to the other yet: how much agrees is not known. */
final class NobodyTied implements SaysWhatAgrees
{
    public function of(int $company, string $dataset, ?Span $days = null): ?Agreement
    {
        return null;
    }

    public function withoutEvidence(int $company): ?int
    {
        return null;
    }
}
