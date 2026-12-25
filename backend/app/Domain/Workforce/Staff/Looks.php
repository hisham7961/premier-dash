<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Workforce\Office\Catalogue;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforcePerson;

/**
 * How somebody looks before anybody chose. An employee begins with the figure of its role, in what that figure usually
 * wears. Where one of the same department is the same figure already, it gets another one of the same shape, found from
 * its number: the same tomorrow as today. What somebody chose is never changed.
 */
final class Looks
{
    /** Called when an employee begins to work in an office. */
    public static function begin(WorkforceDeployment $deployment): void
    {
        $employee = $deployment->employee()->firstOrFail();
        $usual = TemplateCatalogue::get($employee->template_key)?->look ?? [];
        $elsewhere = $employee->kind === WorkforceEmployee::SHARED && WorkforceDeployment::query()->whateverTheOffice()->where('employee_id', $employee->id)->whereKeyNot($deployment->id)->exists();

        if ($elsewhere || ($employee->look !== [] && $employee->look != $usual)) {
            return;
        }

        $beside = WorkforceEmployee::query()->whereIn('id', WorkforceDeployment::query()->select('employee_id')->where('office_id', $deployment->office_id)->where('department_id', $deployment->department_id)
            ->whereKeyNot($deployment->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED, WorkforceDeployment::SUSPENDED]))->get(['id', 'look'])->map(static fn (WorkforceEmployee $one): array => $one->look)->all();
        $look = self::besides((int) $employee->id, $employee->look, $beside);

        if ($look != $employee->look) {
            $employee->update(['look' => $look]);
        }
    }

    /**
     * The look somebody has, or one that differs from those beside them.
     *
     * @param  array<string, string>  $own  empty where none was given
     * @param  list<array<string, string>>  $beside
     * @return array{cast: string, cloth: string, accent: string}
     */
    public static function besides(int $seed, array $own, array $beside): array
    {
        $cast = Catalogue::cast();
        $figures = $cast['cast'];
        $seen = array_count_values(array_filter(array_column($beside, 'cast'), is_string(...)));

        if ($own !== [] && ! isset($seen[$own['cast']])) {
            return $own;
        }

        $shape = $figures[$own['cast'] ?? '']['shape'] ?? null;
        $keys = array_keys(array_filter($figures, static fn (array $one): bool => $shape === null || $one['shape'] === $shape));
        $keys = self::from($keys, $seed);
        // The one that is there the least often; among equals the first from the seed.
        usort($keys, static fn (string $a, string $b): int => ($seen[$a] ?? 0) <=> ($seen[$b] ?? 0));
        $look = self::usual($keys[0]);

        // Where every figure is there already, the cloth tells them apart.
        foreach (self::from($cast['cloths'], $seed) as $cloth) {
            if (! in_array($look, array_map(static fn (array $one): array => array_replace(['cast' => '', 'cloth' => '', 'accent' => ''], $one), $beside), false)) {
                break;
            }

            $look['cloth'] = $cloth;
        }

        return $look;
    }

    /**
     * How a colleague is drawn: as they chose, or, until they do, as a figure found from their number. Nothing about
     * them is concluded from it, and the answer says that it was not chosen.
     *
     * @return array{look: array{cast: string, cloth: string, accent: string}, chosen: bool}
     */
    public static function ofAPerson(WorkforcePerson $person): array
    {
        return $person->look !== [] ? ['look' => $person->look, 'chosen' => true] : ['look' => self::besides((int) $person->id, [], []), 'chosen' => false];
    }

    /** @return array{cast: string, cloth: string, accent: string} */
    private static function usual(string $figure): array
    {
        [$cloth, $accent] = Catalogue::cast()['cast'][$figure]['usual'];

        return compact('cloth', 'accent') + ['cast' => $figure];
    }

    /**
     * @param  list<string>  $keys
     * @return list<string> the same list, begun somewhere else
     */
    private static function from(array $keys, int $seed): array
    {
        $at = crc32('look:'.$seed) % count($keys);

        return [...array_slice($keys, $at), ...array_slice($keys, 0, $at)];
    }
}
