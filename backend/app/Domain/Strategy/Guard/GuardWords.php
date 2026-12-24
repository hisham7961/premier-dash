<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Strategy\Said;

/** The names of what has a name: states, verdicts, outcomes. */
final class GuardWords
{
    public static function verdict(string $verdict): Said
    {
        return Said::of('strategy_guard.verdicts.'.$verdict);
    }

    public static function way(string $way): Said
    {
        return Said::of("strategy_guard.ways.{$way}.name");
    }

    public static function outcome(string $outcome): Said
    {
        return Said::of('strategy_guard.outcomes.'.$outcome);
    }

    public static function guardian(string $guardian): Said
    {
        return Said::of("strategy_guard.guardians.{$guardian}.name");
    }
}
