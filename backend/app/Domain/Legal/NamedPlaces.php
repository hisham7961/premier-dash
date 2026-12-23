<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Legal\Rules\LawOfAPlace;
use App\Models\Jurisdiction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Places as a person reads them, each with whether any reviewed rule reaches it.
 *
 * A place is covered when somebody reviewed its own rules or those of something it is part of,
 * which is how {@see LawOfAPlace} reads them. Which coverage statuses count is stated once, in the
 * view the comparison reads.
 */
final class NamedPlaces
{
    /**
     * @param  list<int>|null  $ids  without it, every place that may be chosen
     * @return array<int, array{id: int, name: string, name_ar: string|null, within: string|null, within_ar: string|null, is_covered: bool}> by id
     */
    public static function of(?array $ids = null): array
    {
        $all = self::registry();
        $covered = self::among($all, $ids);
        $asked = $ids ?? $all->keys()->diff(Jurisdiction::idsSwitchedOff())->all();

        return $all
            ->filter(static fn (Jurisdiction $place): bool => in_array((int) $place->id, $asked, true))
            ->map(static fn (Jurisdiction $place): array => [
                'id' => (int) $place->id,
                'name' => (string) $place->name,
                'name_ar' => $place->name_ar,
                'within' => $all->get($place->parent_id)?->name,
                'within_ar' => $all->get($place->parent_id)?->name_ar,
                'is_covered' => isset($covered[(int) $place->id]),
            ])
            ->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    public static function covered(array $ids): array
    {
        return self::among(self::registry(), $ids);
    }

    /**
     * @param  Collection<int, Jurisdiction>  $all
     * @param  list<int>|null  $ids
     * @return array<int, true>
     */
    private static function among(Collection $all, ?array $ids): array
    {
        $reviewed = DB::table('expansion_comparable_jurisdictions')->pluck('id')->flip();
        $covered = [];

        foreach ($ids ?? $all->keys()->all() as $id) {
            for ($at = $all->get($id), $seen = []; $at !== null && ! isset($seen[$at->id]); $at = $all->get($at->parent_id)) {
                $seen[$at->id] = true;

                if ($reviewed->has($at->id)) {
                    $covered[(int) $id] = true;

                    break;
                }
            }
        }

        return $covered;
    }

    /** @return Collection<int, Jurisdiction> the registry is a list of places, and a short one */
    private static function registry(): Collection
    {
        return Jurisdiction::query()->orderBy('id')->get(['id', 'parent_id', 'name', 'name_ar'])->keyBy('id')->toBase();
    }
}
