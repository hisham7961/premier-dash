<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Workspace\RiskReading;
use App\Models\LegalExecutiveStep;

/**
 * The risk analyst: what stands on the register, and what it could cost.
 *
 * A penalty that could follow and one that was imposed are two figures. Nothing here adds them.
 */
final readonly class Risks implements ExecutiveStep
{
    public function __construct(private RiskReading $risks) {}

    public function key(): string
    {
        return 'risks';
    }

    public function role(): string
    {
        return ExecutiveRoles::RISK_ANALYST;
    }

    public function task(): string
    {
        return 'legal_risk';
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function opens(): array
    {
        return [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];
    }

    public function take(StepAt $at): StepTold
    {
        $read = $this->risks->of($at->entity, RiskDisclosure::visibleTo($at->by));
        $told = new StepTold('penalty_exposure');

        foreach ($read['risks'] as $row) {
            $risk = $row['risk'];
            $told->restsOn([$risk->legal_rule_version_id, $risk->penalty_rule_version_id]);
            $told->found('risk_open', ['severity' => (string) $risk->severity], StepTold::OPEN, ['kind' => 'legal_risk', 'id' => (int) $risk->id]);
        }

        if ($read['proposals'] > 0) {
            $told->found('risks_not_read', ['count' => $read['proposals']], StepTold::OPEN);
        }

        $told->figure('penalty_potential', $read['exposure']['potential'], LegalExecutiveStep::ESTIMATED);
        $told->figure('penalty_imposed', $read['exposure']['imposed'], LegalExecutiveStep::MEASURED);

        // Nothing on the register is no doubt about it. Something on it that nobody can price is.
        if ($read['risks'] !== [] && ! $read['exposure']['potential']->isAvailable() && ! $read['exposure']['imposed']->isAvailable()) {
            $told->doubt('figure:penalty_potential', ['figure' => 'penalty_potential']);
        }

        return $told;
    }
}
