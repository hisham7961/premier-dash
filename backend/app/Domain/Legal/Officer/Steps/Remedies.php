<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\GapsOnFile;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Models\LegalOfficerProposal;

/** What would close each gap, put to whoever is allowed to decide on it. Nothing starts until they do. */
final class Remedies implements OfficerStep
{
    public function __construct(private readonly GapsOnFile $gaps, private readonly OfficerProposals $proposals) {}

    public function key(): string
    {
        return 'remedies';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::PROPOSE_REMEDIES;
    }

    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        $this->proposals->putForward($turn, LegalOfficerProposal::REMEDY, $this->gaps->of($turn));
    }
}
