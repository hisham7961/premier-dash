<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\CompanyAuthority;
use App\Models\StrategyIncident;
use App\Models\User;

/**
 * An incident several guardians see is one. Whoever may not see all of it may still see the part of a guardian whose figures
 * they hold: that part in its own words, and never the title, the ways or the history of the whole.
 */
final class InPart
{
    /** So many of what is open are looked through. */
    private const AT_MOST = 200;

    /** @return list<array{incident: StrategyIncident, guardian: string, part: array<string, mixed>}> what is open and whole for others only */
    public static function openFor(User $reader): array
    {
        $found = [];
        $whole = StrategyIncident::query()->whereIn('state', StrategyIncident::LIVE)->pluck('id')->all();

        foreach (StrategyIncident::query()->whateverItNeeds()->whereIn('state', StrategyIncident::LIVE)->whereNotNull('parts')->whereKeyNot($whole)->orderByDesc('last_changed_at')->limit(self::AT_MOST)->get() as $one) {
            foreach ($one->parts as $guardian => $part) {
                if (self::holds($reader, $part['needs'], (int) $one->legal_entity_id)) {
                    $found[] = ['incident' => $one, 'guardian' => (string) $guardian, 'part' => $part];

                    break;
                }
            }
        }

        return $found;
    }

    /** @return array<string, array<string, mixed>> the parts of others than the one it is told by, as far as they are open to this reader */
    public static function besides(StrategyIncident $one, User $reader): array
    {
        $parts = $one->parts ?? [];

        return array_filter(array_diff_key($parts, [self::teller($one) => true]), static fn (array $part): bool => self::holds($reader, $part['needs'], (int) $one->legal_entity_id));
    }

    /** The guardian whose part the matter is told by, or null for one from before the parts were kept. */
    public static function teller(StrategyIncident $one): ?string
    {
        return array_find_key($one->parts ?? [], static fn (array $part): bool => $part['titled'] == $one->titled && $part['told'] == $one->told);
    }

    /** @param  list<string>  $needs */
    private static function holds(User $reader, array $needs, int $company): bool
    {
        return array_all($needs, static fn (string $one): bool => CompanyAuthority::holdsForEntity($reader, $one, $company));
    }
}
