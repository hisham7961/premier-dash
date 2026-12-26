<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use DomainException;

/** Something about reading that cannot be as it was asked. The code has its sentence in `enterprise_runs.problems`. */
final class RunRefused extends DomainException
{
    /** @param  array<string, scalar>  $with  what stands in the sentence */
    public function __construct(public readonly string $problem, public readonly array $with = [])
    {
        parent::__construct($problem);
    }
}
