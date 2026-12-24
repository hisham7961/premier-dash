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

    public static function of(string $group, string $value): Said
    {
        return Said::of("strategy_chances.{$group}.{$value}");
    }
}
