<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\LegalEntity;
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
