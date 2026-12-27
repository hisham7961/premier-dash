<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Intelligence\WhatIf\Models\Outcome;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use App\Domain\Intelligence\WhatIf\Models\Tried;
use App\Models\WhatIfScenario;

/**
 * What came of a model, as it is kept and as every page reads it: exact to six places, with what a number lacks.
 *
 * @phpstan-type Told array{value: ?string, lacks: ?string}
 * @phpstan-type Case array{lines: array<string, Told>, parts: array<string, array<string, Told>>, limits: list<array{key: string, part: ?string, with: array<string, Told>, tone: string}>}
 * @phpstan-type Result array{by: string, cases: array<string, Case>, differs: list<array<string, ?string>>, sensitivity: list<array<string, ?string>>}
 */
final class Kept
{
    public const int PLACES = 6;

    /** @return Result */
    public static function result(Tried $tried): array
    {
        return ['by' => $tried->by, 'cases' => array_map(static fn (array $case): array => self::outcome($case['out']), $tried->cases), 'differs' => $tried->differs, 'sensitivity' => $tried->sensitivity];
    }

    /** @return Case */
    public static function outcome(Outcome $out): array
    {
        $told = static fn (array $numbers): array => array_map(self::number(...), $numbers);

        return ['lines' => $told($out->lines), 'parts' => array_map($told, $out->parts), 'limits' => array_map(static fn (array $one): array => [...$one, 'with' => $told($one['with'])], $out->limits)];
    }

    /** @return Told */
    private static function number(Number $one): array
    {
        return ['value' => $one->told(self::PLACES), 'lacks' => $one->lacks];
    }

    /** @param  Case  $kept */
    private static function outcomeOf(array $kept): Outcome
    {
        $told = static fn (array $numbers): array => array_map(static fn (array $one): Number => Number::of($one['value'], $one['lacks']), $numbers);

        return new Outcome($told($kept['lines']), array_map($told, $kept['parts']), array_map(static fn (array $one): array => [...$one, 'with' => $told($one['with'])], $kept['limits']));
    }

    /** @return array{0: Supposed, 1: Outcome} what a kept one supposed in the middle, and what came of it */
    public static function middleOf(WhatIfScenario $one): array
    {
        return [Supposed::fromKept($one->assumed['middle']), self::outcomeOf($one->result['cases']['middle'])];
    }

    /**
     * One word for a model, what was supposed and what came of it. The same word is the same to the last digit.
     *
     * @param  array<string, mixed>  $assumed
     * @param  Result  $result
     */
    public static function digest(string $model, int $version, array $assumed, array $result): string
    {
        return hash('sha256', (string) json_encode([$model, $version, $assumed, $result], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
