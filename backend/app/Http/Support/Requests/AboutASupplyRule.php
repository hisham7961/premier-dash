<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** How the bills of a consignment are shared out, or what a supplier is measured by. */
final class AboutASupplyRule implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $says = (array) ($asked['says'] ?? []);
        $said->from('about', 'enterprise_supply.rules.kinds', $asked['kind'] ?? null);

        if (($asked['kind'] ?? null) === 'dividing') {
            $said->from('supply_bill', 'enterprise_supply.costs', $asked['bill'] ?? null)->typed('supply_consignment', $asked['consignment'] ?? null)->from('supply_shared_by', 'enterprise_supply.rules.drivers', $says['by'] ?? null)
                ->items('supply_shares', array_map(static fn (array $one): array => ['en' => $one['article'].' '.$one['part'].'%', 'ar' => $one['article'].' '.$one['part'].'%'], array_values((array) ($asked['shares'] ?? []))));
        } else {
            $said->items('supply_weights', array_map(static fn (string $part, mixed $of): array => ['en' => __('enterprise_supply.suppliers.part.'.$part, [], 'en').' '.(int) $of, 'ar' => __('enterprise_supply.suppliers.part.'.$part, [], 'ar').' '.(int) $of], array_map(strval(...), array_keys($says)), $says));
        }

        $said->typed('why', $asked['why'] ?? null)->typed('version', $asked['version'] ?? null);
    }
}
