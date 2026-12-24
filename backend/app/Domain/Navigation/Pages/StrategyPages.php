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
            new Page('strategy.tower', '/strategy', [P::STRATEGY_VIEW], ['strategy.companies.office.tower']),
            new Page('strategy.briefing', '/strategy/briefing', [P::STRATEGY_VIEW], ['strategy.companies.office.today', 'strategy.companies.office.settings.show']),
            new Page('strategy.office', '/strategy/office', [P::STRATEGY_VIEW], ['strategy.companies.office.meetings.index'], parts: ['ask' => [P::AI_USE, P::STRATEGY_USE_AI], 'speak' => [P::AI_USE, P::AI_USE_VOICE, P::STRATEGY_USE_AI]]),
            new Page('strategy.briefings', '/strategy/briefings', [P::STRATEGY_VIEW], ['strategy.companies.office.briefs.index', 'strategy.companies.office.sent'], parts: ['write' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.brief', '/strategy/briefings/:brief', [P::STRATEGY_VIEW], ['strategy.companies.office.briefs.show'], parts: ['follow' => [P::STRATEGY_PREPARE], 'word' => [P::STRATEGY_USE_AI], 'file' => [P::STRATEGY_EXPORT, P::REPORTS_EXPORT]]),
            new Page('strategy.presence', '/strategy/presence', [P::STRATEGY_VIEW], ['strategy.companies.presence.index', 'strategy.companies.presence.findings.index'], parts: ['look' => [P::STRATEGY_MANAGE_WATCHLISTS]]),
            new Page('strategy.presenceSite', '/strategy/presence/:site', [P::STRATEGY_VIEW], ['strategy.companies.presence.sites.show', 'strategy.companies.presence.sites.pages', 'strategy.companies.presence.findings.index'], parts: ['look' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.channels', '/strategy/channels', [P::STRATEGY_VIEW], ['strategy.companies.presence.channels.index'], parts: ['look' => [P::STRATEGY_MANAGE_WATCHLISTS], 'bring' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.reputation', '/strategy/reputation', [P::STRATEGY_VIEW], ['strategy.companies.presence.mentions.index'], parts: ['name' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.brandScore', '/strategy/brand-score', [P::STRATEGY_VIEW], ['strategy.companies.presence.score.show']),
            new Page('strategy.presenceAdvice', '/strategy/presence-advice', [P::STRATEGY_VIEW], ['strategy.companies.presence.advice.index'], parts: ['decide' => [P::STRATEGY_PREPARE], 'word' => [P::STRATEGY_PREPARE, P::STRATEGY_USE_AI]]),
            new Page('strategy.plans', '/strategy/plans', [P::STRATEGY_VIEW], ['strategy.companies.plans.index'], parts: ['prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.plan', '/strategy/plans/:plan', [P::STRATEGY_VIEW], ['strategy.companies.plans.show', 'strategy.companies.plans.scorecard', 'strategy.companies.plans.roadmap'], parts: ['prepare' => [P::STRATEGY_PREPARE], 'approve' => [P::STRATEGY_APPROVE], 'words' => [P::STRATEGY_USE_AI]]),
            new Page('strategy.objectives', '/strategy/objectives', [P::STRATEGY_VIEW], ['strategy.companies.plans.objectives'], parts: ['prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.initiatives', '/strategy/initiatives', [P::STRATEGY_VIEW], ['strategy.companies.plans.initiatives'], parts: ['prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.analyses', '/strategy/analyses', [P::STRATEGY_VIEW], ['strategy.companies.plans.analyses.index'], parts: ['prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.analysis', '/strategy/analyses/:analysis', [P::STRATEGY_VIEW], ['strategy.companies.plans.analyses.show'], parts: ['prepare' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.health', '/strategy/health', [P::STRATEGY_VIEW], ['strategy.companies.plans.health']),
            new Page('strategy.research', '/strategy/research', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.companies.research.show', 'strategy.companies.research.runs.index']),
            new Page('strategy.run', '/strategy/research/runs/:run', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.companies.research.runs.show']),
            new Page('strategy.finds', '/strategy/finds', [P::STRATEGY_VIEW], ['strategy.companies.finds.index']),
            new Page('strategy.find', '/strategy/finds/:find', [P::STRATEGY_VIEW], ['strategy.companies.finds.show']),
            new Page('strategy.watchlists', '/strategy/watchlists', [P::STRATEGY_VIEW], ['strategy.companies.watchlists.index']),
            new Page('strategy.watchlist', '/strategy/watchlists/:watchlist', [P::STRATEGY_VIEW], ['strategy.companies.watchlists.show']),
            new Page('strategy.watched', '/strategy/watched/:item', [P::STRATEGY_VIEW], ['strategy.companies.watched.show']),
            new Page('strategy.coverage', '/strategy/coverage', [P::STRATEGY_VIEW], ['strategy.companies.coverage.show']),
            new Page('strategy.exclusions', '/strategy/exclusions', [P::STRATEGY_VIEW], ['strategy.companies.exclusions.index']),
            new Page('strategy.onboarding', '/strategy/onboarding', [P::STRATEGY_VIEW], ['strategy.companies.know.profile.questions', 'strategy.companies.know.profile.choices']),
            new Page('strategy.knowledge', '/strategy/knowledge', [P::STRATEGY_VIEW], ['strategy.companies.know.profile.show', 'strategy.companies.know.facts.index', 'strategy.companies.know.profile.choices'], parts: ['imports' => [P::STRATEGY_MANAGE_PROFILE]]),
            new Page('strategy.assets', '/strategy/assets', [P::STRATEGY_VIEW], ['strategy.companies.know.assets.index', 'strategy.companies.know.profile.choices']),
            new Page('strategy.brands', '/strategy/brands', [P::STRATEGY_VIEW], ['strategy.companies.know.brands.index', 'strategy.companies.know.profile.choices']),
            new Page('strategy.brand', '/strategy/brands/:brand', [P::STRATEGY_VIEW], ['strategy.companies.know.brands.show', 'strategy.companies.know.profile.choices']),
            new Page('strategy.sources', '/strategy/sources', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], ['strategy.center.sources.show'], parts: ['sites' => [P::STRATEGY_MANAGE_RESEARCH]]),
            new Page('strategy.site', '/strategy/sources/sites/:host', [P::STRATEGY_VIEW, P::STRATEGY_MANAGE_RESEARCH], ['strategy.center.sources.sites.show']),
            new Page('strategy.readPage', '/strategy/sources/pages/:page', [P::STRATEGY_VIEW, P::STRATEGY_MANAGE_RESEARCH], ['strategy.center.sources.pages.show']),
            new Page('strategy.rivals', '/strategy/competitors', [P::STRATEGY_VIEW], ['strategy.companies.rivals.index'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.rivalsCompare', '/strategy/comparisons', [P::STRATEGY_VIEW], ['strategy.companies.rivals.comparisons.show', 'strategy.companies.rivals.matches.index'], parts: ['judge' => [P::STRATEGY_EVALUATE_SOURCES]]),
            new Page('strategy.rivalsChanges', '/strategy/changes', [P::STRATEGY_VIEW], ['strategy.companies.rivals.changes.index', 'strategy.companies.rivals.outlooks.index', 'strategy.companies.rivals.responses.index'], parts: ['answer' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.rival', '/strategy/competitors/:party', [P::STRATEGY_VIEW], ['strategy.companies.rivals.show'], parts: ['manage' => [P::STRATEGY_MANAGE_WATCHLISTS], 'judge' => [P::STRATEGY_EVALUATE_SOURCES], 'answer' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.guard', '/strategy/guardians', [P::STRATEGY_VIEW], ['strategy.companies.guard.index']),
            new Page('strategy.guardian', '/strategy/guardians/:guardian', [P::STRATEGY_VIEW], ['strategy.companies.guard.guardians.show'], parts: ['settings' => [P::STRATEGY_ADMINISTER]]),
            new Page('strategy.incidents', '/strategy/incidents', [P::STRATEGY_VIEW], ['strategy.companies.guard.incidents.index']),
            new Page('strategy.incident', '/strategy/incidents/:incident', [P::STRATEGY_VIEW], ['strategy.companies.guard.incidents.show'], parts: ['acts' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.remedies', '/strategy/remediation', [P::STRATEGY_VIEW], ['strategy.companies.guard.remedies.index']),
            new Page('strategy.forecasts', '/strategy/forecasts', [P::STRATEGY_VIEW], ['strategy.companies.guard.forecasts.index']),
            new Page('strategy.warRoom', '/strategy/war-room', [P::STRATEGY_VIEW], ['strategy.companies.board_sessions.index', 'strategy.companies.decisions.material'], parts: ['calls' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.boardSession', '/strategy/war-room/:session', [P::STRATEGY_VIEW], ['strategy.companies.board_sessions.show']),
            new Page('strategy.decisions', '/strategy/decisions', [P::STRATEGY_VIEW], ['strategy.companies.inbox.index', 'strategy.companies.decisions.index', 'strategy.companies.requests.index']),
            new Page('strategy.request', '/strategy/decisions/requests/:request', [P::STRATEGY_VIEW], ['strategy.companies.requests.show']),
            new Page('strategy.decision', '/strategy/decisions/:decision', [P::STRATEGY_VIEW], ['strategy.companies.decisions.show'], parts: ['acts' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.accountability', '/strategy/accountability', [P::STRATEGY_VIEW], ['strategy.companies.accountability'], parts: ['lessons' => [P::STRATEGY_APPROVE]]),
            new Page('strategy.opportunities', '/strategy/pipeline', [P::STRATEGY_VIEW], ['strategy.companies.opportunities.index', 'strategy.companies.opportunities.board'], parts: ['acts' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.opportunity', '/strategy/pipeline/:opportunity', [P::STRATEGY_VIEW], ['strategy.companies.opportunities.show'], parts: ['acts' => [P::STRATEGY_PREPARE], 'money' => [P::STRATEGY_VIEW_FINANCE]]),
            new Page('strategy.papers', '/strategy/papers', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE], ['strategy.companies.opportunities.papers.index']),
            new Page('strategy.paper', '/strategy/papers/:paper', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE], ['strategy.companies.opportunities.papers.show'], parts: ['acts' => [P::STRATEGY_PREPARE], 'files' => [P::STRATEGY_EXPORT]]),
            new Page('strategy.capitalOptions', '/strategy/capital-options', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE], ['strategy.companies.capital_options.index'], parts: ['write' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.capitalOption', '/strategy/capital-options/:option', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE], ['strategy.companies.capital_options.show'], parts: ['write' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.portfolio', '/strategy/portfolio', [P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED], ['strategy.group.overview', 'strategy.group.ground'], parts: ['export' => [P::STRATEGY_VIEW_FINANCE, P::STRATEGY_EXPORT, P::REPORTS_EXPORT]]),
            new Page('strategy.portfolioCompare', '/strategy/portfolio/compare', [P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_VIEW_FINANCE], ['strategy.group.performance', 'strategy.group.ahead', 'strategy.group.regions'], parts: ['reports' => [P::FINANCE_VIEW_CONSOLIDATION]]),
            new Page('strategy.portfolioCapital', '/strategy/portfolio/capital', [P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_VIEW_FINANCE], ['strategy.group.capital.index', 'strategy.group.records.index'], parts: ['write' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.portfolioRecords', '/strategy/portfolio/records', [P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED], ['strategy.group.records.index'], parts: ['write' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.portfolioRecord', '/strategy/portfolio/records/:record', [P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED], ['strategy.group.records.show'], parts: ['write' => [P::STRATEGY_PREPARE]]),
            new Page('strategy.officer', '/strategy/officer', [P::STRATEGY_VIEW], ['strategy.companies.officer.show', 'strategy.companies.officer.runs.index'], parts: ['answer' => [P::STRATEGY_PREPARE], 'mandate' => [P::STRATEGY_ADMINISTER]]),
            new Page('strategy.assistant', '/strategy/assistant', [P::STRATEGY_VIEW], ['strategy.companies.officer.workspace'], parts: ['ask' => [P::STRATEGY_USE_AI]]),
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
