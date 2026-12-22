<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\GapsOnFile;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\LegalOfficerProposal;
use App\Models\LegalRisk;

/**
 * Gaps that belong on the risk register and are not on it.
 *
 * Suggested, and not written there: how bad each is and how likely is for a person to say.
 */
final class Risks implements OfficerStep
{
    private const WORTH_RECORDING = [GapsOnFile::DUTY_LATE, GapsOnFile::REGISTRATION_LAPSED, GapsOnFile::NOT_REGISTERED];

    public function __construct(private readonly GapsOnFile $gaps, private readonly OfficerProposals $proposals) {}

    public function key(): string
    {
        return 'risks';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::FIND_DUTIES_AND_RISKS;
    }

    public function part(): ?string
    {
        return CapabilityRegister::RISKS;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        $known = LegalRisk::query()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES)
            ->whereNotNull('legal_obligation_id')
            ->pluck('id', 'legal_obligation_id')
            ->all();

        $found = [];

        foreach ($this->gaps->of($turn) as $gap) {
            if (in_array($gap['gap'], self::WORTH_RECORDING, true) && ! isset($known[$gap['obligation_id'] ?? 0])) {
                $found[] = [...$gap, 'needs_permission' => Permissions::LEGAL_MANAGE_OBLIGATIONS];
            }
        }

        $turn->read('risk', $known);
        $this->proposals->putForward($turn, LegalOfficerProposal::RISK, $found);
    }
}
