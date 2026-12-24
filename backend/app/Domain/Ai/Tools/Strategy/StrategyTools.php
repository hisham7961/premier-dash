<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Strategy;

use App\Domain\Ai\Tools\Definitions as Tool;

/** Everything the assistant may read of the strategic center. None of them writes. */
final class StrategyTools
{
    /** @var list<class-string<StrategyTool>> */
    public const ALL = [
        Tool\StrategyOverviewTool::class, Tool\StrategyWaitingTool::class, Tool\StrategyChangesTool::class, Tool\StrategyFindTool::class,
        Tool\StrategyProfileTool::class, Tool\StrategyCompetitorsTool::class, Tool\StrategyMarketsTool::class, Tool\StrategyOpportunitiesTool::class,
        Tool\StrategyIncidentsTool::class, Tool\StrategyPlansTool::class, Tool\StrategyDecisionsTool::class, Tool\StrategyBriefsTool::class, Tool\StrategyCostsTool::class, Tool\StrategyAdviserTool::class,
        Tool\StrategyPortfolioTool::class, Tool\StrategyDraftTool::class,
    ];
}
