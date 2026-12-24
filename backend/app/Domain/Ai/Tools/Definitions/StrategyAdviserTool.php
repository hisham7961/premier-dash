<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Officer\Material;
use App\Domain\Strategy\Officer\OfficerPages;
use App\Domain\Strategy\Officer\TermsInWords;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOfficerStep;
use App\Models\User;

/** What the strategy adviser of one company may do, what it did and what it waits for. */
final class StrategyAdviserTool extends StrategyTool
{
    private const STEPS = 12;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly Mandates $mandates)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_adviser';
    }

    public function purpose(): string
    {
        return 'What you yourself may do for this company without being asked, what needs a person, what was done in the last days, and what stands still and why. Use it when somebody asks what you do or why something was not done.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $id = (int) $who->company->id;
        $link = OfficerPages::officer($id);
        $mandate = $this->mandates->of($id);

        foreach (Duties::ALL as $duty) {
            $lines->add(TermsInWords::duty($duty), Said::of('strategy_cso.modes.'.$mandate->modeOf($duty)), Kinds::APPROVED, link: $link);
        }

        foreach (Material::ALL as $one) {
            $lines->add(Said::of('strategy_cso.material.'.$one), Said::of('strategy_cso.tools.needs_a_person'), link: $link);
        }

        foreach (StrategyOfficerStep::query()->where('legal_entity_id', $id)->orderByDesc('id')->limit(self::STEPS)->get() as $one) {
            $lines->add(TermsInWords::part($one->part), Said::of('strategy_cso.steps.'.$one->state), Kinds::CARRIED_OUT, $one->why === null ? null : Said::of('strategy_cso.why.'.$one->why), $one->due_on->toDateString(), $link, ['step', (int) $one->id]);
        }
    }
}
