<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Reconcile\MayRead;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\OfficeNeeds;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Models\EnterpriseLeak;
use App\Models\FabricCase;

/**
 * Work over the connectivity center. Each reads a fixed set of its pages, one company after the other, and ends in what it
 * found with the sources, the days and the version it rests on. None of them changes anything here or outside.
 *
 * A page the reader may not open is named as missing and the rest is told. Only the first of a skill has to be open.
 */
final class Connected extends Shelf
{
    /** @return list<Ability> */
    public static function skills(): array
    {
        return [
            self::over('campaign_diagnosis', ['marketing', 'commercial'], ['marketing.overview', 'marketing.campaigns', 'marketing.budget', 'marketing.claims'], instead: ['margin_explained', 'social_channels'], more: [Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::FINANCE_VIEW_PROFIT, Permissions::TARGETS_VIEW]),
            self::over('margin_explained', ['finance', 'commercial', 'products'], ['commerce.selling', 'commerce.products', 'commerce.prices', 'treasury.fees'], instead: ['commerce', 'campaign_diagnosis'], more: [Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_BANK_BALANCES]),
            self::over('settlement_check', ['finance'], ['treasury.payouts', 'treasury.gateways'], cases: [FabricCase::PAYMENT_PAYOUT, FabricCase::PAYOUT_BANK, FabricCase::FEE], instead: ['losses_sought', 'cash_followed'], more: [Permissions::FINANCE_VIEW_BANK_BALANCES]),
            self::over('cash_followed', ['finance'], ['treasury.position', 'treasury.due', 'treasury.ahead', 'treasury.working_capital'], cases: [FabricCase::PAYOUT_BANK], instead: ['cash_forecast', 'settlement_check']),
            self::over('consignment_followed', ['operations', 'products'], ['supply.consignments', 'supply.landed', 'supply.buying'], instead: ['carrier_judged'], more: [Permissions::INVENTORY_VIEW_VALUATION, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING, Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::LEGAL_VIEW]),
            self::over('carrier_judged', ['operations'], ['supply.delivery', 'supply.returns', 'treasury.cod'], cases: [FabricCase::COD], instead: ['consignment_followed', 'promises_checked'], more: [Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::LEGAL_VIEW]),
            self::over('service_looked_at', ['operations', 'data'], ['technology.services', 'technology.clouds', 'technology.recurring'], events: true, instead: ['source_checked'], more: [Permissions::TARGETS_VIEW], version: 2),
            self::over('process_traced', ['operations', 'strategy'], ['excellence.process', 'excellence.holdups', 'excellence.recurring'], instead: ['improvement_weighed'], more: [Permissions::ENTERPRISE_VIEW_TECHNOLOGY, Permissions::FINANCE_VIEW_EXPENSES]),
            self::skill('source_checked', 'read_records', ['data', 'operations'], [Permissions::ENTERPRISE_VIEW], [self::tool('enterprise_sources', AsksATool::COMPANY), self::view('data.trust'), self::events()],
                opens: array_values(array_unique([...self::opens('data.trust'), ...self::ofEvents()])), needs: [OfficeNeeds::ENTERPRISE], instead: ['figure_traced'], version: 2),
            self::skill('figure_traced', 'read_records', ['finance', 'data', 'audit'], [Permissions::ENTERPRISE_VIEW, Permissions::ENTERPRISE_VIEW_TRUST], [self::tool('enterprise_trace', AsksATool::COMPANY, takes: ['figure'], requires: ['figure'], overDays: true)],
                opens: self::whatFiguresRestOn(Permissions::ENTERPRISE_VIEW_TRUST), needs: [OfficeNeeds::ENTERPRISE], instead: ['source_checked'], version: 2),
            self::over('improvement_weighed', ['strategy', 'operations', 'finance'], ['excellence.improvements', 'excellence.value', 'excellence.learned'], instead: ['process_traced', 'losses_sought']),
            self::skill('promises_checked', 'read_records', ['legal', 'products', 'operations', 'finance'], [Permissions::ENTERPRISE_VIEW, Permissions::ENTERPRISE_VIEW_SUPPLY, Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE],
                [self::tool('enterprise_terms', AsksATool::COMPANY, takes: ['kind'], overDays: true)], opens: [Permissions::ENTERPRISE_VIEW_COMMERCE, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING, Permissions::FINANCE_VIEW_PAYABLES, Permissions::ENTERPRISE_VIEW_TREASURY, Permissions::ENTERPRISE_VIEW_TECHNOLOGY, Permissions::FINANCE_VIEW_PROFIT],
                needs: [OfficeNeeds::ENTERPRISE], instead: ['consignment_followed'], review: 'person'),
            self::skill('change_tried', 'read_records', ['strategy', 'finance', 'marketing', 'commercial'], [Permissions::ENTERPRISE_VIEW, Permissions::ENTERPRISE_SIMULATE],
                [self::tool('enterprise_scenario', AsksATool::COMPANY, takes: ['question', 'suppose', 'currency'], requires: ['question'], overDays: true)], opens: self::whatFiguresRestOn(Permissions::ENTERPRISE_SIMULATE), needs: [OfficeNeeds::ENTERPRISE], instead: ['improvement_weighed', 'campaign_diagnosis'], version: 2),
            self::over('losses_sought', ['finance', 'commercial', 'audit'], ['treasury.leaks', 'commerce.leaks'], cases: FabricCase::KINDS, instead: ['settlement_check', 'margin_explained'], more: array_merge(...array_map(LeakKinds::needsOf(...), [...LeakKinds::CASES, ...EnterpriseLeak::KINDS]))),
        ];
    }

    /**
     * A skill over pages, the first of which it cannot do without.
     *
     * What it may ask for holds every right of all it reads, so that whoever holds them is not told that something is kept back.
     *
     * @param  list<string>  $domains
     * @param  list<string>  $views
     * @param  list<string>  $cases  kinds of what does not agree
     * @param  list<string>  $instead
     * @param  list<string>  $more  what opens a part of one of its pages
     */
    private static function over(string $key, array $domains, array $views, array $cases = [], bool $events = false, array $instead = [], array $more = [], int $version = 1): Ability
    {
        $ways = array_map(self::view(...), $views);
        $rights = array_merge($more, ...array_map(self::opens(...), $views), ...array_map(MayRead::needs(...), $cases));

        // Every kind is one question, a few of them are asked one after the other.
        foreach ($cases === FabricCase::KINDS ? [[]] : array_map(static fn (string $kind): array => ['kind' => $kind], $cases) as $of) {
            $ways[] = self::tool('enterprise_cases', AsksATool::COMPANY, $of);
            $rights[] = Permissions::FINANCE_VIEW;
        }

        if ($events) {
            $ways[] = self::events();
            $rights = [...$rights, ...self::ofEvents()];
        }

        $needs = self::opens($views[0]);

        return self::skill($key, 'read_records', $domains, $needs, $ways, opens: array_values(array_diff(array_unique($rights), $needs)), needs: [OfficeNeeds::ENTERPRISE], instead: $instead, version: $version);
    }

    private static function events(): AsksATool
    {
        return self::tool('enterprise_events', AsksATool::COMPANY, ['severity' => 'warning'], overDays: true);
    }

    /** @return list<string> */
    private static function ofEvents(): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (string $type): ?string => EventType::of($type)->needs(), EventType::all()))));
    }

    /** @return list<string> what any figure of the center may rest on, beside the right without which the skill does nothing. None rests on a privileged paper. */
    private static function whatFiguresRestOn(string $beside): array
    {
        return array_values(array_diff(EnterpriseGround::mayRestOn(), RightsOfEmployees::FOR_PEOPLE, [Permissions::ENTERPRISE_VIEW, Permissions::LEGAL_VIEW_PRIVILEGED, $beside]));
    }

    private static function view(string $key): AsksATool
    {
        return self::tool('enterprise_views', AsksATool::COMPANY, ['view' => $key, 'against' => 'previous'], overDays: app(Views::class)->get($key)->definition()->isOfDays);
    }

    /** @return list<string> */
    private static function opens(string $view): array
    {
        return Views::permissionsOf(app(Views::class)->get($view)->definition());
    }
}
