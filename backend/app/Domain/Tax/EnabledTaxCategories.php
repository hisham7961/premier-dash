<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use App\Models\CompanyTaxSetting;

/**
 * The return lines one company files under, as the owner has declared them.
 *
 * `enabled_categories` was collected, echoed back and labelled "Return lines in use", and read by
 * nothing: every one of the eleven categories was offered against every tax of every company
 * whatever the owner had enabled. The owner decided on 2026-12-19 that it should narrow the menu.
 *
 * It narrows a menu; it never contradicts Odoo's record. `TaxCategory::candidatesFor()` rules out
 * what the posted figures rule out, and this rules out what the owner has said they do not file —
 * two different questions, both applied, neither able to widen the other.
 */
final class EnabledTaxCategories
{
    /**
     * Narrow a candidate list to the categories this company's owner enabled.
     *
     * An empty or absent list means all of them, not none. A company nobody has configured must
     * not lose its categories: the control was shipped off by default on every company in the
     * installation, so reading silence as "files nothing" would take the whole menu away from
     * every company at once — the opposite of what the setting is for.
     *
     * `UNKNOWN` always survives. It is not a return line the owner files under; it is the absence
     * of a declaration, and `TaxConsistency` reports a tax that has it. Dropping it would leave a
     * tax that had been categorised with no way back to undecided.
     *
     * @param  list<string>  $candidates
     * @return list<string>
     */
    public static function narrow(array $candidates, CompanyTaxSetting $settings): array
    {
        $enabled = $settings->enabled_categories;

        if (! is_array($enabled) || $enabled === []) {
            return $candidates;
        }

        return array_values(array_filter(
            $candidates,
            static fn (string $category): bool => $category === TaxCategory::UNKNOWN
                || in_array($category, $enabled, true),
        ));
    }
}
