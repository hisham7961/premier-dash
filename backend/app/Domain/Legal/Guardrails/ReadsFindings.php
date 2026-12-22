<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use Carbon\CarbonImmutable;

/**
 * Where a guardrail gets what it knows.
 *
 * A seam, so that the moment this cannot answer is a moment that can be rehearsed: every policy says
 * what it does then, and a promise about an outage nobody has tried is not a promise.
 */
interface ReadsFindings
{
    public function about(int $legalEntityId, CarbonImmutable $asOf): EntityStanding;
}
