<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

/**
 * What the registers say about one legal person at one moment.
 */
final readonly class EntityStanding
{
    /**
     * @param  list<int>  $jurisdictionLineage  its own place and every place above it, nearest first
     * @param  list<string>  $activityCodes
     * @param  list<Finding>  $findings
     * @param  array<int, string>  $staleRules  why each cited rule version may not be leaned on, by id
     */
    public function __construct(
        public int $legalEntityId,
        public array $jurisdictionLineage,
        public array $activityCodes,
        public array $findings,
        public array $staleRules = [],
    ) {}
}
