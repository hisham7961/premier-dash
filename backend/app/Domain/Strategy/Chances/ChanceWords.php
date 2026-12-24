<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Said;

/** The names of what has a name here: stages, types, answers. */
final class ChanceWords
{
    /** @return array{value: string, label: Said} */
    public static function coded(string $group, string $value): array
    {
        return ['value' => $value, 'label' => self::of($group, $value)];
    }

    /**
     * @param  list<string>  $values
     * @return list<array{value: string, label: Said}>
     */
    public static function list(string $group, array $values): array
    {
        return array_map(static fn (string $one): array => self::coded($group, $one), $values);
    }

    public static function of(string $group, string $value): Said
    {
        return Said::of("strategy_chances.{$group}.{$value}");
    }
}
