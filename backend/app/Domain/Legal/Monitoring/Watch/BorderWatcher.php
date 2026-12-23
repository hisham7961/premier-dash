<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Freshness;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Invoices and bills with somebody in another country.
 *
 * Found by the country on the partner's own card, joined by the account it came from as well as its
 * number there, because two Odoo accounts number their partners independently. A card with no
 * country says nothing either way, and is counted as not looked at.
 */
final class BorderWatcher implements Watcher
{
    public const ACROSS = 'dealings_crossed_a_border';

    public const NO_COUNTRY = 'some_partners_state_no_country';

    public const NO_HOME = 'the_entity_states_no_country';

    public const NOT_READ = 'invoices_were_never_read';

    public function subject(): string
    {
        return MonitoringSubjects::INTERNATIONAL_TRANSACTIONS;
    }

    public function look(Look $at): Sightings
    {
        $seen = new Sightings;
        $why = $at->whyNoDocuments();

        if ($why !== null) {
            return $seen->couldNotLook($why);
        }

        $home = strtoupper((string) $at->entity->country_code);

        if ($home === '') {
            return $seen->couldNotLook(self::NO_HOME);
        }

        foreach ($at->companyIds as $company) {
            // Asked one at a time: together, either of them having been read would answer for both.
            if (! Freshness::hasEverSynced(['invoices'], [$company]) || ! Freshness::hasEverSynced(['partners'], [$company])) {
                $seen->couldNotLook(self::NOT_READ, $company);

                continue;
            }

            $dealings = $this->posted($company, $at->from, $at->to);
            $across = $dealings->clone()->whereNotNull('p.country_code')->where('p.country_code', '!=', '')
                ->whereRaw('upper(p.country_code) <> ?', [$home]);

            if ($dealings->clone()->where(static fn ($q) => $q->whereNull('p.country_code')->orWhere('p.country_code', ''))->exists()) {
                $seen->couldNotLook(self::NO_COUNTRY, $company);
            }

            $seen->saw(new Sighting(
                self::ACROSS,
                Sighting::records('invoice', $across->clone()->orderBy('i.id')->limit(Sighting::LISTED)->pluck('i.id')),
                $company,
                [Permissions::FINANCE_VIEW],
                '/invoices',
                lasts: false,
                howMany: $across->clone()->count(),
            ));
        }

        return $seen;
    }

    private function posted(int $company, string $from, string $to): Builder
    {
        return DB::table('invoices as i')
            ->leftJoin('partners as p', static fn ($join) => $join
                ->on('p.odoo_id', '=', 'i.partner_odoo_id')
                ->on('p.odoo_connection_id', '=', 'i.odoo_connection_id'))
            ->where('i.company_id', $company)
            ->where('i.state', 'posted')
            ->whereNull('i.removed_at')
            ->whereIn('i.move_type', [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES])
            ->whereBetween('i.date', [$from, $to]);
    }
}
