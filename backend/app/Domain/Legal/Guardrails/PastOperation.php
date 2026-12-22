<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use Carbon\CarbonImmutable;

/**
 * Something that was done, so that a policy can be asked what it would have said about it.
 *
 * It carries no name of whoever did it. A dry run is about the policy, and a list of who exported
 * what is another question with another permission.
 */
final readonly class PastOperation
{
    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @param  array<string, string|int|bool|null>  $summary
     * @param  bool  $listed  false where it may be counted and not spelled out
     */
    public function __construct(
        public string $operation,
        public CarbonImmutable $at,
        public array $companyIds,
        public array $legalEntityIds,
        public string $subjectKey,
        public array $summary = [],
        public bool $listed = true,
    ) {}
}
