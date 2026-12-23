<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\Request;

/** The legal entities a question names in `entities`, as a list or as one word with commas. */
final class NamedEntities
{
    /** @return list<int> */
    public static function ids(Request $request): array
    {
        $asked = $request->input('entities');

        return array_values(array_unique(array_map(intval(...), is_array($asked) ? $asked : explode(',', (string) $asked))));
    }

    /** Whether the question is about every one the reader may open, in the one word for that. */
    public static function all(Request $request): bool
    {
        $asked = $request->input('entities');

        return is_string($asked) && strtolower(trim($asked)) === ScopeSelection::ALL;
    }

    /**
     * Those one list is asked about: every one this reader may open, or the ones that were named.
     *
     * More than one costs the permission to combine. The door asks for it already, and it is asked again
     * here, so that a list cannot be had over several companies on an address the door was not told of.
     *
     * @return list<LegalEntity>|null null where one that was named is not found, or where none was named
     *
     * @throws CombinedScopeNotPermitted
     */
    public static function asked(Request $request): ?array
    {
        $all = self::all($request);
        $ids = $all ? [] : self::ids($request);
        $reader = $request->user();

        if (($all || count($ids) > 1) && ! ($reader instanceof User && $reader->hasPermission(Permissions::REPORTS_VIEW_COMBINED))) {
            throw CombinedScopeNotPermitted::forLegalEntities();
        }

        // The scope of the request is what this reader was given and nothing past it.
        return $all
            ? LegalEntity::query()->orderBy('name')->orderBy('id')->get()->all()
            : (self::find($ids) ?: null);
    }

    /**
     * None at all where one of them is not found: an answer that left it out would read as being
     * about every one of them.
     *
     * @param  list<int>  $ids
     * @return list<LegalEntity>
     */
    public static function find(array $ids): array
    {
        $found = LegalEntity::query()->whereKey($ids)->orderBy('name')->orderBy('id')->get()->all();

        return count($found) === count($ids) ? $found : [];
    }
}
