<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One look at one entity: whose books may be read for it, today where it is, and which days. */
final readonly class Look
{
    /** @param  list<int>  $companyIds  verified, active and followed at the moment of looking */
    public function __construct(
        public LegalEntity $entity,
        public array $companyIds,
        public string $today,
        public string $from,
        public string $to,
        public ?CarbonImmutable $lastLookedAt = null,
    ) {}

    public function entityId(): int
    {
        return (int) $this->entity->id;
    }

    public function page(string $path): string
    {
        return $path.'?entity='.$this->entityId();
    }
}
