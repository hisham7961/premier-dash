<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Legal\JurisdictionRegistry;
use App\Models\Jurisdiction;
use Illuminate\Support\Collection;

/**
 * The countries a product's file answers for.
 *
 * One kept for a bloc holds for the countries under it on the register of places. One kept for an emirate,
 * a state or a zone holds there alone, and the books know the country of a customer and not the part of it,
 * so they cannot say whether what was sold went there.
 */
final class FileReach
{
    /** Places whose papers hold for a customer anywhere in the country. */
    private const WHOLE = ['country', 'federal', JurisdictionRegistry::BLOC];

    public static function isWhole(Jurisdiction $place): bool
    {
        return in_array($place->level, self::WHOLE, true);
    }

    /**
     * The countries each place is in or holds, by the place's id.
     *
     * @param  Collection<int, Jurisdiction>  $places
     * @return array<int, list<string>>
     */
    public static function countries(Collection $places): array
    {
        return $places->unique('id')->mapWithKeys(static fn (Jurisdiction $place): array => [
            (int) $place->id => $place->level === JurisdictionRegistry::BLOC
                ? Jurisdiction::query()->whereKey(Jurisdiction::idsWithin((int) $place->id))->where('level', 'country')->pluck('country_code')->all()
                : [$place->country_code],
        ])->all();
    }
}
