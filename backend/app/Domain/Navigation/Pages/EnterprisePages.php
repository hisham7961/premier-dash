<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/**
 * The connectivity and operational intelligence center. `enterprise` stands in the main menu, opens with the tower and
 * leads to the other areas, which stand in a menu of its own: the main menu has one line of it and no more.
 *
 * An area answers everybody who may view the center, and says itself which right it asks for besides. A piece that has
 * a page of its own adds the row under its area with the addresses it opens with.
 */
final class EnterprisePages
{
    /** @return list<Page> */
    public static function all(): array
    {
        $area = static fn (string $key): Page => new Page('enterprise.'.$key, '/enterprise/'.$key, [P::ENTERPRISE_VIEW], ['enterprise.center.show']);

        return [
            new Page('enterprise', '/enterprise', [P::ENTERPRISE_VIEW], ['enterprise.center.show']),
            $area('integrations'),
            $area('data'),
            $area('marketing'),
            $area('commerce'),
            $area('treasury'),
            $area('supply'),
            $area('technology'),
            $area('excellence'),
            // One matter with everybody who saw it, and the weights the scores are made with.
            new Page('enterprise.alert', '/enterprise/tower/alerts/:alert', [P::ENTERPRISE_VIEW], ['enterprise.companies.tower.alerts.show']),
            new Page('enterprise.request', '/enterprise/tower/requests/:request', [P::ENTERPRISE_VIEW], ['enterprise.companies.tower.requests.show']),
            new Page('enterprise.weights', '/enterprise/tower/weights', [P::ENTERPRISE_VIEW, P::STRATEGY_VIEW], ['strategy.companies.score_models.index'], parts: ['propose' => [P::STRATEGY_ADMINISTER]]),
            // What can be connected, the way through it, one account with all that hangs on it, and a source out of an account of another company.
            new Page('enterprise.catalogue', '/enterprise/integrations/catalogue', [P::ENTERPRISE_VIEW], ['enterprise.companies.connectors.index', 'enterprise.companies.accounts.index'], parts: ['connect' => [P::ENTERPRISE_CONNECT]]),
            new Page('enterprise.provider', '/enterprise/integrations/catalogue/:provider', [P::ENTERPRISE_VIEW], ['enterprise.companies.connectors.show'], parts: ['connect' => [P::ENTERPRISE_CONNECT]]),
            new Page('enterprise.account', '/enterprise/integrations/accounts/:account', [P::ENTERPRISE_VIEW], ['enterprise.companies.accounts.show', 'enterprise.companies.accounts.health'], parts: ['connect' => [P::ENTERPRISE_CONNECT], 'reprocess' => [P::ENTERPRISE_REPROCESS]]),
            new Page('enterprise.connect', '/enterprise/integrations/accounts/:account/connect', [P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], ['enterprise.companies.accounts.show', 'enterprise.companies.accounts.life']),
            new Page('enterprise.consent', '/enterprise/connect/back', [P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], ['enterprise.companies.accounts.consent.end']),
            new Page('enterprise.source', '/enterprise/integrations/sources/:source', [P::ENTERPRISE_VIEW], ['enterprise.companies.sources.show', 'enterprise.companies.streams.index']),
            new Page('enterprise.hosts', '/enterprise/integrations/hosts', [P::ENTERPRISE_VIEW], ['enterprise.companies.hosts.index'], parts: ['connect' => [P::ENTERPRISE_CONNECT], 'approve' => [P::ENTERPRISE_ADMINISTER]]),
            // Statements and tables brought by hand, and one of them.
            new Page('enterprise.files', '/enterprise/integrations/files', [P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], ['enterprise.companies.files.index']),
            new Page('enterprise.file', '/enterprise/integrations/files/:id', [P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], ['enterprise.companies.files.show']),
            // Whether two records are one, and what one is made of.
            new Page('enterprise.matches', '/enterprise/matches', [P::ENTERPRISE_VIEW, P::ENTERPRISE_MATCH], ['enterprise.companies.matches.index']),
            new Page('enterprise.match', '/enterprise/matches/:match', [P::ENTERPRISE_VIEW, P::ENTERPRISE_MATCH], ['enterprise.companies.matches.show']),
            new Page('enterprise.thing', '/enterprise/things/:thing', [P::ENTERPRISE_VIEW, P::ENTERPRISE_MATCH], ['enterprise.companies.things.show']),
            // What was tried in advertising, and what its creatives are about.
            new Page('enterprise.experiments', '/enterprise/marketing/experiments', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], ['enterprise.companies.experiments.index'], parts: ['write' => [P::ENTERPRISE_IMPROVE]]),
            new Page('enterprise.experiment', '/enterprise/marketing/experiments/:experiment', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], ['enterprise.companies.experiments.show'], parts: ['write' => [P::ENTERPRISE_IMPROVE]]),
            new Page('enterprise.creative_themes', '/enterprise/marketing/themes', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], ['enterprise.companies.creative_themes.index'], parts: ['write' => [P::ENTERPRISE_IMPROVE]]),
            // The accounts of a company at its banks, what a person restricted there, and what each movement was.
            new Page('enterprise.accounts', '/enterprise/treasury/accounts', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES], ['enterprise.companies.treasury.accounts', 'enterprise.companies.treasury.movements']),
            // What a company hangs on, its plans for the day something is gone with one of them, and how things are done there.
            new Page('enterprise.things_we_need', '/enterprise/excellence/hangs-on', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], ['enterprise.companies.continuity.things.index'], parts: ['keep' => [P::ENTERPRISE_KEEP_CONTINUITY]]),
            new Page('enterprise.plans', '/enterprise/excellence/plans', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], ['enterprise.companies.continuity.plans.index', 'enterprise.companies.continuity.things.index'], parts: ['keep' => [P::ENTERPRISE_KEEP_CONTINUITY]]),
            new Page('enterprise.plan', '/enterprise/excellence/plans/:plan', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], ['enterprise.companies.continuity.plans.show'], parts: ['keep' => [P::ENTERPRISE_KEEP_CONTINUITY]]),
            new Page('enterprise.procedure', '/enterprise/excellence/procedures/:procedure', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], ['enterprise.companies.procedures.show'], parts: ['keep' => [P::ENTERPRISE_KEEP_PROCEDURES]]),
            new Page('enterprise.procedure.new', '/enterprise/excellence/procedures/new', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_KEEP_PROCEDURES], ['enterprise.companies.procedures.choices']),
            new Page('enterprise.procedure.writing', '/enterprise/excellence/procedures/:procedure/writing', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_KEEP_PROCEDURES], ['enterprise.companies.procedures.choices', 'enterprise.companies.procedures.show']),
            // What contracts promise in numbers, and one term beside the passage it rests on.
            new Page('enterprise.agreements', '/enterprise/agreements', [P::ENTERPRISE_VIEW], ['enterprise.companies.terms.index'], parts: ['keep' => [P::ENTERPRISE_KEEP_TERMS]], any: [P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_KEEP_TERMS]),
            new Page('enterprise.agreement', '/enterprise/agreements/:term', [P::ENTERPRISE_VIEW], ['enterprise.companies.terms.show'], parts: ['keep' => [P::ENTERPRISE_KEEP_TERMS]], any: [P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_KEEP_TERMS]),
            // What is agreed on how work runs, what it should come to, and what could be behind what stands out.
            new Page('enterprise.improvement', '/enterprise/excellence/improvements/:improvement', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], ['enterprise.companies.improvements.show'], parts: ['improve' => [P::ENTERPRISE_IMPROVE], 'verify' => [P::ENTERPRISE_VERIFY_VALUE]]),
            new Page('enterprise.improvement.new', '/enterprise/excellence/improvements/new', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_IMPROVE], ['enterprise.companies.improvements.choices']),
            new Page('enterprise.leak', '/enterprise/leaks/:leak', [P::ENTERPRISE_VIEW], ['enterprise.companies.leaks.show']),
            new Page('enterprise.processes', '/enterprise/excellence/processes', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS], ['enterprise.companies.operations.agreements', 'enterprise.companies.operations.hypotheses']),
            new Page('enterprise.supply_rules', '/enterprise/supply/rules', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_SUPPLY], ['enterprise.companies.supply.rules'], parts: ['rules' => [P::ENTERPRISE_KEEP_TERMS], 'looks' => [P::INVENTORY_VIEW, P::ENTERPRISE_RECONCILE]]),
            // Where money does not agree, one such case, what may pass, and the way from an order to its money.
            new Page('enterprise.cases', '/enterprise/cases', [P::ENTERPRISE_VIEW], ['enterprise.companies.cases.index']),
            new Page('enterprise.case', '/enterprise/cases/:case', [P::ENTERPRISE_VIEW], ['enterprise.companies.cases.show']),
            new Page('enterprise.tolerances', '/enterprise/cases/tolerances', [P::ENTERPRISE_VIEW, P::ENTERPRISE_RECONCILE], ['enterprise.companies.cases.tolerances']),
            new Page('enterprise.money', '/enterprise/money', [P::ENTERPRISE_VIEW], ['enterprise.companies.money.agreed']),
            new Page('enterprise.money.way', '/enterprise/money/:kind/:origin/:key', [P::ENTERPRISE_VIEW], ['enterprise.companies.money.way']),
            // The least an article is sold for, and why a store has another price.
            new Page('enterprise.price_rules', '/enterprise/commerce/price-rules', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE], ['enterprise.companies.price_rules.index'], parts: ['propose' => [P::ENTERPRISE_KEEP_TERMS]]),
            // What happened at the sources with its trace, what follows of each kind, and what providers told by themselves.
            new Page('enterprise.events', '/enterprise/events', [P::ENTERPRISE_VIEW], ['enterprise.companies.events.index'], parts: ['again' => [P::ENTERPRISE_REPROCESS]]),
            new Page('enterprise.event', '/enterprise/events/:event', [P::ENTERPRISE_VIEW], ['enterprise.companies.events.show']),
            new Page('enterprise.follows', '/enterprise/events/follows', [P::ENTERPRISE_VIEW], ['enterprise.companies.event_follows.index'], parts: ['choose' => [P::ENTERPRISE_ADMINISTER]]),
            new Page('enterprise.messages', '/enterprise/messages', [P::ENTERPRISE_VIEW], ['enterprise.companies.messages.index', 'enterprise.companies.hooks.index'], parts: ['connect' => [P::ENTERPRISE_CONNECT]]),
            // What contradicts or changed, one contradiction, and which source is believed.
            new Page('enterprise.questions', '/enterprise/questions', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TRUST], ['enterprise.companies.trust.conflicts.index', 'enterprise.companies.trust.drifts.index']),
            new Page('enterprise.conflict', '/enterprise/questions/conflicts/:conflict', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TRUST], ['enterprise.companies.trust.conflicts.show']),
            new Page('enterprise.authority', '/enterprise/authority', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TRUST], ['enterprise.companies.trust.authorities.index', 'enterprise.companies.trust.targets.index']),
            // Connectors written here, one version of one, and one that is being written.
            new Page('enterprise.connectors', '/enterprise/connectors/written', [P::ENTERPRISE_VIEW], ['enterprise.companies.builder.versions.index'], parts: ['write' => [P::ENTERPRISE_BUILD_CONNECTORS]]),
            new Page('enterprise.connector.version', '/enterprise/connectors/written/:version', [P::ENTERPRISE_VIEW], ['enterprise.companies.builder.versions.show']),
            new Page('enterprise.connector.writing', '/enterprise/connectors/writing/:proposal', [P::ENTERPRISE_VIEW], ['enterprise.companies.builder.proposals.show'], any: [P::ENTERPRISE_BUILD_CONNECTORS, P::ENTERPRISE_APPROVE_CONNECTORS]),
            // Where it is turned on, which is asked while it is off.
            // What a project is measured against, and whose a cost of a service is.
            new Page('enterprise.project_plans', '/enterprise/technology/plans', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TECHNOLOGY], ['enterprise.companies.project_plans.index'], parts: ['propose' => [P::ENTERPRISE_PLAN_BUDGETS]]),
            new Page('enterprise.project_plan', '/enterprise/technology/plans/:plan', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TECHNOLOGY], ['enterprise.companies.project_plans.show']),
            // Budgets in versions: what one person writes, another approves and everybody is measured against.
            new Page('enterprise.budgets', '/enterprise/budgets', [P::ENTERPRISE_VIEW, P::TARGETS_VIEW], ['enterprise.companies.budgets.index'], parts: ['plan' => [P::ENTERPRISE_PLAN_BUDGETS]]),
            new Page('enterprise.budget', '/enterprise/budgets/:version', [P::ENTERPRISE_VIEW, P::TARGETS_VIEW], ['enterprise.companies.budgets.show'], parts: ['plan' => [P::ENTERPRISE_PLAN_BUDGETS]]),
            new Page('enterprise.cost_rules', '/enterprise/technology/cost-rules', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TECHNOLOGY], ['enterprise.companies.cost_rules.index'], parts: ['propose' => [P::ENTERPRISE_PLAN_BUDGETS]]),
            new Page('enterprise.settings', '/enterprise/settings', [P::ENTERPRISE_VIEW], ['enterprise.center.show'], parts: ['turn' => [P::ENTERPRISE_ADMINISTER]]),
            // What stops reading, how long what came is kept, and who holds which right.
            new Page('enterprise.stops', '/enterprise/settings/stops', [P::ENTERPRISE_VIEW], ['enterprise.companies.reading_stops.index'], parts: ['stop' => [P::ENTERPRISE_CONNECT], 'everywhere' => [P::ENTERPRISE_ADMINISTER]]),
            new Page('enterprise.keeping', '/enterprise/settings/keeping', [P::ENTERPRISE_VIEW, P::ENTERPRISE_ADMINISTER], ['enterprise.companies.keeping.index']),
            new Page('enterprise.holders', '/enterprise/settings/holders', [P::ENTERPRISE_VIEW, P::ENTERPRISE_ADMINISTER], ['enterprise.companies.holders.index']),
        ];
    }
}
