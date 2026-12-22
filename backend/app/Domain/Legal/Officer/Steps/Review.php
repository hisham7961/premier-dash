<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\ReviewsTogether;
use App\Models\LegalOfficerItem;

/**
 * Ask the executives for the month's review of the entity, once in the month.
 *
 * It only asks. The review runs by itself afterwards, on the authority this run has, and what it wants
 * done outside is put to a person like anything else.
 */
final class Review implements OfficerStep
{
    public function __construct(private readonly ReviewsTogether $reviews) {}

    public function key(): string
    {
        return 'review';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::PROPOSE_REMEDIES;
    }

    public function part(): ?string
    {
        return CapabilityRegister::WORKSPACE;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        $turn->make('executive_review', LegalOfficerItem::AS_A_PROPOSAL, fn (): ?int => $this->reviews->monthly($turn));
    }
}
