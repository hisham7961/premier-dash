<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\WhatIf\Coming\ForecastFigure;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Strategy\Said;
use App\Domain\Access\Permissions as P;

/** The figures of all areas of which it is said what may come, beside each other and never added up: a sale of commerce and one of marketing are the same sale. */
final class TowerAhead extends TellsWhatMayCome
{
    /** The areas in the order of their pages, each with the right its page asks for. */
    private const array OF = ['marketing' => P::ENTERPRISE_VIEW_MARKETING, 'commerce' => P::ENTERPRISE_VIEW_COMMERCE, 'supply' => P::ENTERPRISE_VIEW_SUPPLY, 'technology' => P::ENTERPRISE_VIEW_TECHNOLOGY];

    /** Areas whose own page tells what may come by a statement and not by a figure. */
    private const array LEADS = ['treasury' => P::ENTERPRISE_VIEW_TREASURY, 'excellence' => P::ENTERPRISE_VIEW_OPERATIONS];

    protected function area(): string
    {
        return 'tower';
    }

    protected function answers(): array
    {
        return ['X10.1', 'S15.3.2', 'S15.3.3', 'D09.11'];
    }

    protected function datasets(): array
    {
        return ['orders', 'ad_days', 'parcels', 'subscriptions', 'cost_lines'];
    }

    protected function question(): string
    {
        return 'group';
    }

    protected function coverageOf(Ask $ask): array
    {
        return app(AdAccounts::class)->coverage($ask->companies, 'orders', ...($ask->reader->can(P::ENTERPRISE_VIEW_MARKETING) ? ['ad_days'] : []));
    }

    protected function comings(Ask $ask): array
    {
        $of = AdFigures::for($ask);
        $found = [];

        foreach (self::OF as $area => $right) {
            // One figure for each area: whoever wants more of one goes to its page.
            $lead = $ask->reader->can($right) ? array_find(ForecastFigure::of($area), static fn (ForecastFigure $one): bool => $ask->reader->firstMissing($one->needs()) === null) : null;

            if ($lead !== null) {
                $found[$lead->key] = $this->may->of($lead, $of);
            }
        }

        return $found;
    }

    protected function waysOn(Ask $ask): Leads
    {
        $companies = 'companies='.implode(',', $ask->companies);
        $ways = [];

        foreach ([...self::OF, ...self::LEADS] as $area => $right) {
            if ($ask->reader->can($right)) {
                $ways[] = ['key' => $area, 'title' => Page::word('coming.of.'.$area.'.title'), 'says' => null, 'link' => '/enterprise/'.$area.'/ahead?'.$companies];
            }
        }

        return new Leads('ways', Page::word('blocks.leads'), [...$ways, ...parent::waysOn($ask)->leads]);
    }
}
