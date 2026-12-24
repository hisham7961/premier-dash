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
            new Page('strategy.rivals', '/strategy/rivals', [P::STRATEGY_VIEW], ['strategy.companies.rivals.index'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.rivalsCompare', '/strategy/rivals/compare', [P::STRATEGY_VIEW], ['strategy.companies.rivals.comparisons.show', 'strategy.companies.rivals.matches.index'], parts: ['judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.rivalsChanges', '/strategy/rivals/changes', [P::STRATEGY_VIEW], ['strategy.companies.rivals.changes.index', 'strategy.companies.rivals.outlooks.index', 'strategy.companies.rivals.responses.index'], parts: ['answer' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.rival', '/strategy/rivals/:party', [P::STRATEGY_VIEW], ['strategy.companies.rivals.show'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES], 'answer' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.budget', '/strategy/budget', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.companies.budget.show']),
            new Page('strategy.settings', '/strategy/settings', [P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER], ['strategy.center.switch.show', 'strategy.center.settings.show']),
        ];
    }
}
