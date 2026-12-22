<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use Illuminate\Support\Facades\DB;

/**
 * Whose business one attempt is, split so that each gets its own answer.
 *
 * Only a verified link joins a company to a legal person. A proposed one is somebody's guess, and
 * holding one company's report over another's breach on the strength of a guess is the mistake the
 * two states exist to prevent.
 */
final class UnitReader
{
    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @return list<GuardedUnit>
     */
    public function of(array $companyIds, array $legalEntityIds): array
    {
        $companyIds = self::ids($companyIds);
        $legalEntityIds = self::ids($legalEntityIds);

        if ($companyIds === [] && $legalEntityIds === []) {
            return [];
        }

        $links = DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->where(static fn ($either) => $either
                ->whereIn('company_id', $companyIds)
                ->orWhereIn('legal_entity_id', $legalEntityIds))
            ->orderBy('legal_entity_id')
            ->orderBy('company_id')
            ->get(['legal_entity_id', 'company_id']);

        /** @var array<int, list<int>> $held */
        $held = array_fill_keys($legalEntityIds, []);
        $matched = [];

        foreach ($links as $link) {
            $held[(int) $link->legal_entity_id][] = (int) $link->company_id;
            $matched[(int) $link->company_id] = true;
        }

        $units = [];

        foreach ($held as $entityId => $all) {
            $touched = array_values(array_intersect($all, $companyIds));

            // A legal person named on its own is touched through all its companies.
            $units[] = new GuardedUnit((int) $entityId, $touched === [] ? $all : $touched);
        }

        foreach ($companyIds as $companyId) {
            if (! isset($matched[$companyId])) {
                $units[] = new GuardedUnit(null, [$companyId]);
            }
        }

        return $units;
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        sort($ids);

        return $ids;
    }
}
