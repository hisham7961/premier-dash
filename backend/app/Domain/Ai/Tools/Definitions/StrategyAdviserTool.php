<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\HowItStands;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Officer\Material;
use App\Domain\Strategy\Officer\OfficerPages;
use App\Domain\Strategy\Officer\OfficerTells;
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

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly Mandates $mandates, private readonly EntityClock $clock)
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
        $stands = HowItStands::of($who->company, $this->mandates, $this->clock);
        $lines->add(Said::of('strategy_cso.tower.title'), match ($stands->state) {
            HowItStands::PAUSED => OfficerTells::paused($stands),
            HowItStands::STOPPED, HowItStands::MANDATE_ENDED, HowItStands::NEVER_WORKED => Said::of('strategy_cso.tower.'.$stands->state),
            default => Said::of('strategy_cso.tools.adviser_works'),
        }, link: $link);

        // Where nothing lets it do anything now, no duty is told as if it were done.
        foreach ($stands->terms === null ? [] : Duties::ALL as $duty) {
            $lines->add(TermsInWords::duty($duty), Said::of('strategy_cso.modes.'.$stands->terms->modeOf($duty)), $stands->mandate->approved === null ? null : Kinds::APPROVED, link: $link);
        }

        foreach (Material::ALL as $one) {
            $lines->add(Said::of('strategy_cso.material.'.$one), Said::of('strategy_cso.tools.needs_a_person'), link: $link);
        }

        foreach ($lines->first(StrategyOfficerStep::query()->where('legal_entity_id', $id)->orderByDesc('id'), self::STEPS) as $one) {
            $lines->add(TermsInWords::part($one->part), Said::of('strategy_cso.steps.'.$one->state), in_array($one->state, [StrategyOfficerStep::DONE, StrategyOfficerStep::PARTLY], true) ? Kinds::CARRIED_OUT : null, $one->why === null ? null : Said::of('strategy_cso.why.'.$one->why), $one->due_on->toDateString(), $link, ['step', (int) $one->id]);
        }
    }
}
