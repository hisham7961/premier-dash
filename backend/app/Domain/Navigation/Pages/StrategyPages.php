<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/**
 * The strategic center, one row for each page that is built. {@see Page} says what stands in a row.
 *
 * Every address begins with `/strategy`. What a page asks is the permission of its first request, and
 * `strategy.view` beside it needs no row, because every permission of the center rests on it. None is
 * opened to an adviser.
 */
final class StrategyPages
{
    /** @return list<Page> */
    public static function all(): array
    {
        return [
            new Page('strategy.sources', '/strategy/sources', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.center.sources.show'], parts: ['sites' => [P::STRATEGY_MANAGE_RESEARCH]]),
            new Page('strategy.site', '/strategy/sources/sites/:host', [P::STRATEGY_VIEW, P::STRATEGY_MANAGE_RESEARCH], ['strategy.center.sources.sites.show']),
            new Page('strategy.readPage', '/strategy/sources/pages/:page', [P::STRATEGY_VIEW, P::STRATEGY_MANAGE_RESEARCH], ['strategy.center.sources.pages.show']),
            new Page('strategy.guard', '/strategy/guard', [P::STRATEGY_VIEW], ['strategy.companies.guard.index']),
            new Page('strategy.guard.guardian', '/strategy/guard/guardians/:guardian', [P::STRATEGY_VIEW], ['strategy.companies.guard.guardians.show'], parts: ['settings' => [P::STRATEGY_ADMINISTER]]),
            new Page('strategy.guard.incidents', '/strategy/guard/incidents', [P::STRATEGY_VIEW], ['strategy.companies.guard.incidents.index']),
            new Page('strategy.guard.incident', '/strategy/guard/incidents/:incident', [P::STRATEGY_VIEW], ['strategy.companies.guard.incidents.show'], parts: ['acts' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.guard.remedies', '/strategy/guard/remedies', [P::STRATEGY_VIEW], ['strategy.companies.guard.remedies.index']),
            new Page('strategy.guard.forecasts', '/strategy/guard/forecasts', [P::STRATEGY_VIEW], ['strategy.companies.guard.forecasts.index']),
            new Page('strategy.budget', '/strategy/budget', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.companies.budget.show']),
            new Page('strategy.settings', '/strategy/settings', [P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER], ['strategy.center.switch.show', 'strategy.center.settings.show']),
        ];
    }
}
