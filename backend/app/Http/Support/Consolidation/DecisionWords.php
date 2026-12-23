<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Http\Support\GateWords;

/** Why a decision about a group was refused: in the gate's words where the gate refused it, and in ours where we did. */
final class DecisionWords
{
    /**
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function of(array $problems): array
    {
        return GateWords::of($problems, 'consolidation');
    }
}
