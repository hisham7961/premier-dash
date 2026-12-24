<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use Illuminate\Support\Facades\DB;

/**
 * Which sets of convertible units are the same kind of quantity, in one Odoo account or in several.
 *
 * Inside one account Odoo's own number of the set answers it. Between two accounts that number says
 * nothing: the fifth category is volume in one and weight in the other, and an Odoo 19 has no
 * categories at all. What the two can share is what they count in, so there the name of the reference
 * unit is compared, and each account goes on converting with its own ratios into it.
 *
 * A set whose reference unit is not named, or whose name an account uses for two sets, is like
 * nothing in another account: whether its quantities may be added there is not known.
 */
final class UnitKinds
{
    /** @var array<string, string> what {@see UnitBasis::group()} gives => the kind */
    private array $kinds = [];

    /**
     * @param  list<string>  $groups  as {@see UnitBasis::group()} gives them
     * @return list<string> the kinds they are of, each once
     */
    public function of(array $groups): array
    {
        if (array_diff($groups, array_keys($this->kinds)) !== []) {
            $this->read();
        }

        return array_values(array_unique(array_map(fn (string $group): string => $this->kinds[$group] ?? $group, $groups)));
    }

    /** Units are few hundreds at most, and a name is only its own beside all the others of its account. */
    private function read(): void
    {
        $sets = DB::table('units_of_measure as u')
            ->whereRaw(UnitBasis::group('u').' is not null')
            ->groupBy('u.odoo_connection_id')
            ->groupByRaw(UnitBasis::group('u'))
            ->selectRaw('u.odoo_connection_id as account, '.UnitBasis::group('u').' as grp, min(u.reference_name) as reference, count(distinct u.reference_name) as names')
            ->get();

        $met = [];

        foreach ($sets as $set) {
            $name = mb_strtolower(trim((string) $set->reference));

            if ($name !== '' && (int) $set->names === 1) {
                $met[(int) $set->account][$name][] = (string) $set->grp;
            }
        }

        $this->kinds = $sets->mapWithKeys(static fn (object $set): array => [(string) $set->grp => (string) $set->grp])->all();

        foreach ($met as $names) {
            foreach ($names as $name => $groups) {
                if (count($groups) === 1) {
                    $this->kinds[$groups[0]] = 'named:'.$name;
                }
            }
        }
    }
}
