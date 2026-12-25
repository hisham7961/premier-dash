<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Discovery\AimKind;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\AsksForAStudy;
use App\Domain\Workforce\Skills\Ways\BeginsAnOpportunity;
use App\Domain\Workforce\Skills\Ways\DraftsAPlan;
use App\Domain\Workforce\Skills\Ways\Fields;
use App\Domain\Workforce\Skills\Ways\HearsTheCenter;
use App\Domain\Workforce\Skills\Ways\OpensADecision;
use App\Domain\Workforce\Skills\Ways\ReadsOurChannels;
use App\Domain\Workforce\Skills\WhatIsThere;

/** The strategic center, asked for what it found, and given what an employee prepared. The web is read by its research alone. */
final class Strategy extends Shelf
{
    public static function skills(): array
    {
        $view = [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_USE_AI];
        $more = [Permissions::STRATEGY_VIEW_SOURCES, Permissions::STRATEGY_VIEW_FINANCE, Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::SALES_VIEW];
        $on = [WhatIsThere::STRATEGY];
        $ask = static fn (string $tool, array $takes = [], array $requires = []): AsksATool => self::tool($tool, AsksATool::COMPANY, takes: $takes, requires: $requires);

        return [
            self::skill('market_research', 'read_records', ['strategy', 'marketing'], $view, [$ask('strategy_markets'), new HearsTheCenter('markets')], opens: $more, needs: $on, instead: ['public_research']),

            self::skill('public_research', 'research_public', ['strategy', 'marketing', 'products'], [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_VIEW_SOURCES, Permissions::STRATEGY_MANAGE_WATCHLISTS], [new AsksForAStudy],
                opens: [Permissions::STRATEGY_USE_AI], needs: $on, instead: ['market_research', 'rivals_and_prices'], data: 'public', reach: 'public', effect: 'draft', cost: 'research'),

            self::skill('product_and_price_research', 'research_public', ['strategy', 'commercial', 'products'], [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_VIEW_SOURCES, Permissions::STRATEGY_MANAGE_WATCHLISTS], [new AsksForAStudy([AimKind::PRODUCT])],
                opens: [Permissions::STRATEGY_USE_AI], needs: $on, instead: ['rivals_and_prices'], data: 'public', reach: 'public', effect: 'draft', cost: 'research'),

            self::skill('rivals_and_prices', 'read_records', ['strategy', 'commercial', 'marketing'], $view, [$ask('strategy_competitors'), new HearsTheCenter('rivals')], opens: $more, needs: $on, instead: ['product_and_price_research']),

            self::skill('website_review', 'read_records', ['marketing', 'strategy'], $view, [new HearsTheCenter('presence', 'presence:')], opens: $more, needs: $on, instead: ['reputation'], data: 'public'),

            self::skill('social_channels', 'read_records', ['marketing'], $view, [new ReadsOurChannels], opens: $more, needs: $on, instead: ['website_review'], data: 'public'),

            self::skill('reputation', 'read_records', ['marketing', 'strategy'], $view, [new HearsTheCenter('presence', 'mention:')], opens: $more, needs: $on, instead: ['website_review'], data: 'public'),

            self::skill('opportunity_analysis', 'read_records', ['strategy', 'commercial'], $view, [$ask('strategy_opportunities', ['stage' => Fields::words(40)]), new HearsTheCenter('chances')], opens: $more, needs: $on, instead: ['market_research']),

            self::skill('opportunity_draft', 'propose_strategy', ['strategy', 'commercial', 'marketing', 'products'], [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE], [new BeginsAnOpportunity],
                needs: $on, instead: ['opportunity_analysis'], effect: 'draft', review: 'person'),

            self::skill('plan_follow_up', 'read_records', ['strategy', 'finance'], $view, [$ask('strategy_plans'), new HearsTheCenter('plans')], opens: $more, needs: $on, instead: ['financial_analysis']),

            self::skill('plan_draft', 'propose_strategy', ['strategy', 'finance'], [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE], [new DraftsAPlan],
                opens: [Permissions::STRATEGY_VIEW_FINANCE, Permissions::FINANCE_VIEW, Permissions::SALES_VIEW], needs: $on, instead: ['plan_follow_up', 'what_if'], effect: 'draft', review: 'person'),

            self::skill('decision_analysis', 'read_records', ['strategy', 'finance', 'legal'], $view, [$ask('strategy_decisions', ['decision_id' => Fields::number(), 'state' => Fields::words(40)])], opens: $more, needs: $on, instead: ['opportunity_analysis']),

            self::skill('decision_draft', 'propose_decision', ['strategy', 'finance', 'legal', 'commercial', 'marketing', 'operations'], [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE], [new OpensADecision],
                needs: $on, instead: ['decision_analysis'], effect: 'draft', review: 'person'),

            self::skill('executive_brief', 'read_records', ['strategy'], $view, [$ask('strategy_briefs', ['kind' => Fields::words(40), 'brief_id' => Fields::number()]), $ask('strategy_waiting')], opens: $more, needs: $on, instead: ['decision_analysis', 'plan_follow_up']),

            // The one skill that sets companies side by side. It is asked in an office of a group, by whoever holds the right for the portfolio.
            self::skill('group_portfolio', 'read_records', ['strategy', 'finance'], [...$view, Permissions::STRATEGY_VIEW_PORTFOLIO], [self::tool('strategy_portfolio', AsksATool::OFFICE)],
                opens: $more, needs: [WhatIsThere::A_GROUP, ...$on], instead: ['financial_analysis', 'executive_brief'], reach: 'group'),
        ];
    }
}
