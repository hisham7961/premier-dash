<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * Which jurisdictions a legal entity answers to on a date, and their ancestors.
 *
 * An entity registered in an emirate answers to the emirate and to the country above it, so each
 * jurisdiction brings its lineage. Establishments count while they are open and registrations while
 * they are in force: a branch closed last year does not create this year's obligations.
 *
 * One walk, because "which law applies here" and "whose rules are missing here" have to be asked of
 * the same list. If they were not, a country could be in neither.
 */
final class EntityJurisdictions
{
    /** @return list<int> the nearest first, then what is above it */
    public static function idsOn(LegalEntity $entity, string $date): array
    {
        $ids = [];

        foreach (self::on($entity, $date) as $jurisdiction) {
            $ids[] = (int) $jurisdiction->id;
        }

        return $ids;
    }

    /** @return list<Jurisdiction> */
    public static function on(LegalEntity $entity, string $date): array
    {
        $direct = [];

        if ($entity->jurisdiction_id !== null) {
            $direct[] = (int) $entity->jurisdiction_id;
        }

        $establishments = $entity->establishments()
            ->whereNotNull('jurisdiction_id')
            ->where(fn ($q) => $q->whereNull('opened_on')->orWhereDate('opened_on', '<=', $date))
            ->where(fn ($q) => $q->whereNull('closed_on')->orWhereDate('closed_on', '>=', $date))
            ->pluck('jurisdiction_id');

        $registrations = $entity->registrations()
            ->whereNotNull('jurisdiction_id')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->pluck('jurisdiction_id');

        foreach ([$establishments, $registrations] as $set) {
            foreach ($set as $id) {
                $direct[] = (int) $id;
            }
        }

        $found = [];

        foreach (array_values(array_unique($direct)) as $id) {
            $jurisdiction = Jurisdiction::query()->find($id);

            if (! $jurisdiction instanceof Jurisdiction) {
                continue;
            }

            foreach ($jurisdiction->lineage() as $node) {
                $found[(int) $node->id] ??= $node;
            }
        }

        return array_values($found);
    }
}
