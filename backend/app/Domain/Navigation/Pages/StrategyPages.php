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
            new Page('strategy.onboarding', '/strategy/onboarding', [P::STRATEGY_VIEW], ['strategy.companies.know.profile.questions', 'strategy.companies.know.profile.choices']),
            new Page('strategy.knowledge', '/strategy/knowledge', [P::STRATEGY_VIEW], ['strategy.companies.know.profile.show', 'strategy.companies.know.facts.index', 'strategy.companies.know.profile.choices'], parts: ['imports' => [P::STRATEGY_MANAGE_PROFILE]]),
            new Page('strategy.assets', '/strategy/assets', [P::STRATEGY_VIEW], ['strategy.companies.know.assets.index', 'strategy.companies.know.profile.choices']),
            new Page('strategy.brands', '/strategy/brands', [P::STRATEGY_VIEW], ['strategy.companies.know.brands.index', 'strategy.companies.know.profile.choices']),
            new Page('strategy.brand', '/strategy/brands/:brand', [P::STRATEGY_VIEW], ['strategy.companies.know.brands.show', 'strategy.companies.know.profile.choices']),
            new Page('strategy.sources', '/strategy/sources', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.center.sources.show'], parts: ['sites' => [P::STRATEGY_MANAGE_RESEARCH]]),
            new Page('strategy.site', '/strategy/sources/sites/:host', [P::STRATEGY_VIEW, P::STRATEGY_MANAGE_RESEARCH], ['strategy.center.sources.sites.show']),
            new Page('strategy.readPage', '/strategy/sources/pages/:page', [P::STRATEGY_VIEW, P::STRATEGY_MANAGE_RESEARCH], ['strategy.center.sources.pages.show']),
            new Page('strategy.budget', '/strategy/budget', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.companies.budget.show']),
            new Page('strategy.expansion', '/strategy/expansion', [P::STRATEGY_VIEW], ['strategy.companies.markets.comparison', 'strategy.companies.markets.entries.index'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS], 'prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.entry', '/strategy/expansion/:entry', [P::STRATEGY_VIEW], ['strategy.companies.markets.entries.show'], parts: ['prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.markets', '/strategy/markets', [P::STRATEGY_VIEW], ['strategy.companies.markets.index'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS]]),
            new Page('strategy.market', '/strategy/markets/:market', [P::STRATEGY_VIEW], ['strategy.companies.markets.show', 'strategy.companies.markets.facts.index', 'strategy.companies.markets.offers'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES], 'prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.gaps', '/strategy/gaps', [P::STRATEGY_VIEW], ['strategy.companies.markets.gaps.index'], parts: ['judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.partners', '/strategy/partners', [P::STRATEGY_VIEW], ['strategy.companies.markets.partners.index'], parts: ['judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.partner', '/strategy/partners/:party', [P::STRATEGY_VIEW], ['strategy.companies.markets.partners.show'], parts: ['judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.settings', '/strategy/settings', [P::STRATEGY_VIEW, P::STRATEGY_ADMINISTER], ['strategy.center.switch.show', 'strategy.center.settings.show']),
        ];
    }
}
