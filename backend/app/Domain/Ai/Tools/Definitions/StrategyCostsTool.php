<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Spend\ResearchInTheCenter;
use App\Models\ResearchBudget;
use App\Models\User;

/** What one company may spend on research, and how it stands. */
final class StrategyCostsTool extends StrategyTool
{
    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly ResearchInTheCenter $research, private readonly EntityClock $clock)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_costs';
    }

    public function purpose(): string
    {
        return 'What was approved for research and the assistant of the company, for which part, and whether what was approved is used up. No budget means that only free sources are read.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $today = $this->clock->today($who->company);

        foreach ($this->research->cards(new TowerAsk($who, $reader, DateRange::of($today->startOfMonth()->toDateString(), $today->toDateString()))) as $card) {
            $lines->add($card->title, $card->said, state: Said::of('strategy_cso.tools.states.'.$card->state), on: $card->asOf, link: $card->link);
        }

        foreach (ResearchBudget::query()->where('legal_entity_id', $who->company->id)->whereIn('state', [ResearchBudget::IN_FORCE, ResearchBudget::WAITING])->orderBy('id')->get() as $one) {
            $lines->add(Said::of($one->module === null ? 'strategy_spend.all_research' : 'strategy_spend.modules.'.$one->module), $one->month_usd === null ? Said::of('strategy_spend.approval.nothing_paid') : null,
                $one->state === ResearchBudget::IN_FORCE ? Kinds::APPROVED : Kinds::SUGGESTION, Said::of('strategy_cso.tools.budget_states.'.$one->state), $one->until?->toDateString(), '/strategy/budget', ['budget', (int) $one->id],
                $one->month_usd === null ? [] : ['month' => [Said::of('strategy_cso.tools.columns.month'), Metric::ok(Money::of((string) $one->month_usd, 'USD'))]]);
        }
    }
}
