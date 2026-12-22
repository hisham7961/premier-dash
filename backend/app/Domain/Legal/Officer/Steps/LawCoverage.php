<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Rules\RulesInForce;

/**
 * Which of the places the entity answers to have law here that somebody approved.
 *
 * A place without any is said to have none, and nothing about it is guessed. Looking the law up costs
 * money, so a person asks for that on the place's own page.
 */
final class LawCoverage implements OfficerStep
{
    public function __construct(private readonly RulesInForce $rules) {}

    public function key(): string
    {
        return 'law_coverage';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::RESEARCH_THE_LAW;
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
        $today = $turn->today->toDateString();
        $places = EntityJurisdictions::idsOn($turn->entity, $today);
        $turn->read('jurisdiction', $places);

        if ($places === []) {
            $turn->couldNot('nowhere_on_record');
        }

        $turn->couldNot('no_approved_law_there', count(array_filter(
            $places,
            fn (int $place): bool => ! $this->rules->covers($place, $today),
        )));
    }
}
