<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Notifications\PartsAtRest;

/** The parts of the compliance centre that are turned off, as the notice service asks about them. */
final readonly class CentrePartsAtRest implements PartsAtRest
{
    public function __construct(private CapabilityStates $states) {}

    public function silences(string $type, ?int $legalEntityId, ?int $companyId): bool
    {
        $part = CapabilityRegister::ownerOfNotice($type);

        return $part !== null && ! match (true) {
            $legalEntityId !== null => $this->states->isOn($part->key, $legalEntityId),
            $companyId !== null => $this->states->awakeCompanies($part->key, [$companyId]) !== [],
            default => $this->states->isOnEverywhere($part->key),
        };
    }
}
