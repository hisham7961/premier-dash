<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\LegalEntity;
use App\Models\User;
use Tests\Support\StrategyRecords\OneOfEach;

/**
 * One row in each table of the strategic center, for one company.
 *
 * Each part of the center says how its own are made, in a class of `tests/Support/StrategyRecords` with
 * the name of the part. `LegalEntityIsolationTest` reads them all as another company and finds none.
 */
final class StrategyRecords
{
    /** @return list<OneOfEach> */
    public static function parts(): array
    {
        $names = array_diff(array_map(static fn (string $file): string => basename($file, '.php'), glob(__DIR__.'/StrategyRecords/*.php') ?: []), ['OneOfEach']);

        return array_values(array_map(static fn (string $name): OneOfEach => new (__CLASS__.'\\'.$name), $names));
    }

    /** @return array<string, array{0: class-string, 1: string}> as `LegalEntityIsolationTest::scopedModels()` has them */
    public static function models(): array
    {
        return array_merge(...array_map(static fn (OneOfEach $part): array => array_map(
            static fn (string $model): array => [$model, 'legal_entity_id'],
            $part->models(),
        ), self::parts()));
    }

    public static function makeFor(LegalEntity $company, User $by): void
    {
        foreach (self::parts() as $part) {
            $part->makeFor($company, $by);
        }
    }
}
