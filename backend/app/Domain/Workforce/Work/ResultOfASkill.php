<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;

/** The result of a skill as it is kept with the step that used it, and read back as the same thing. */
final class ResultOfASkill
{
    /** @return array<string, mixed> */
    public static function written(SkillResult $result): array
    {
        return ['figures' => array_map(static fn (Figure $one): array => $one->toArray(), $result->figures)] + get_object_vars($result);
    }

    /** @param  array<string, mixed>  $kept */
    public static function read(array $kept): SkillResult
    {
        return new SkillResult(
            (string) $kept['state'], $kept['why'] ?? null, array_map(self::figure(...), $kept['figures'] ?? []), $kept['tables'] ?? [], $kept['findings'] ?? [], $kept['sources'] ?? [],
            $kept['coverage'] ?? null, $kept['unknown'] ?? [], $kept['restsOn'] ?? [], $kept['made'] ?? [], $kept['words'] ?? null,
        );
    }

    /** @param  array<string, mixed>  $one */
    public static function figure(array $one): Figure
    {
        return new Figure(
            (string) $one['key'], $one['label'], $one['value'] ?? null, $one['unit'] ?? null, $one['currency'] ?? null, $one['basis'] ?? null, $one['as_of'] ?? null, $one['source'] ?? null, $one['unknown'] ?? null, (bool) ($one['estimated'] ?? false),
        );
    }
}
