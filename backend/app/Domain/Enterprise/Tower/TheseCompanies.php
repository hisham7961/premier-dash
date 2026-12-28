<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;

/** The companies a page is about. Several parts of it want them, and they are read once. */
final class TheseCompanies
{
    /**
     * @param  list<int>  $ids
     * @return array<int, LegalEntity> by their number
     */
    public static function of(array $ids): array
    {
        // Under the name the pages of the center read them by.
        return ReadOnce::of('companies asked about '.implode(',', $ids), static function () use ($ids): array {
            $found = LegalEntity::query()->whereKey($ids)->get()->keyBy('id');

            return array_filter(array_combine($ids, array_map(static fn (int $one): ?LegalEntity => $found->get($one), $ids)));
        });
    }
}
