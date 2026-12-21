<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Tax\TaxPosition;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * Whose books are a legal entity's, and what currency they add up in.
 *
 * Two questions every figure about an entity has to answer before it adds anything, and the
 * owner's standing instruction is that there are to be no duplicate systems. A second copy of
 * *which companies count* is a bad thing to have two of: the copies drift, one starts counting a
 * company the other excludes, and the symptom is two screens disagreeing about a business's
 * turnover with nothing in either to say why. Extracted from {@see TaxPosition}
 * when {@see DerivedFigures} needed the same two answers.
 *
 * ## Only verified links count
 *
 * A proposed link is somebody — or something — saying a company *probably* belongs to this
 * entity. Attributing turnover on a probably is how a figure becomes evidence in the wrong file,
 * and a registration threshold decided that way is an obligation asserted about the wrong
 * business. The count left out for that reason travels with every answer, because a figure over
 * three of five companies that does not say so will be read as covering all five.
 */
final class EntityBooks
{
    /**
     * The companies whose books are this entity's, and only those.
     *
     * @return list<int>
     */
    public static function verifiedCompanies(LegalEntity $entity): array
    {
        return DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', 'verified')
            ->distinct()
            ->pluck('company_id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    /** Linked but not verified: counted, named as excluded, and never summed. */
    public static function proposedCompanyCount(LegalEntity $entity): int
    {
        return DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', 'proposed')
            ->distinct()
            ->count('company_id');
    }

    /**
     * The currency a figure about this entity is stated in, or null where there is no one answer.
     *
     * The entity's own functional currency where it declares one — a legal entity files in the
     * currency of its jurisdiction, not in whichever currency its Odoo company happens to keep
     * books in. Where it declares none, the company currency of its companies, but **only if they
     * agree**: adding dinars to dirhams because both are "the company currency" is the error this
     * falls back through rather than into.
     *
     * @param  list<int>  $companies
     */
    public static function currencyFor(LegalEntity $entity, array $companies): ?string
    {
        $declared = $entity->functional_currency;

        if (is_string($declared) && $declared !== '') {
            return strtoupper($declared);
        }

        if ($companies === []) {
            return null;
        }

        $currencies = DB::table('companies')
            ->whereIn('id', $companies)
            ->distinct()
            ->pluck('currency_code')
            ->filter()
            ->map(static fn ($code): string => strtoupper((string) $code))
            ->unique()
            ->values();

        return $currencies->count() === 1 ? (string) $currencies->first() : null;
    }
}
