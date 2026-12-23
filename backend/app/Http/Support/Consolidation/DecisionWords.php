<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Approvals\ApprovalWords;
use App\Http\Support\Refusal;

/** Why a decision about a group was refused: in the gate's words where the gate refused it, and in ours where we did. */
final class DecisionWords
{
    /**
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function of(array $problems): array
    {
        $said = [];

        foreach (array_unique($problems) as $problem) {
            $gates = ApprovalWords::SENTENCES[$problem] ?? null;
            $said[] = $gates === null ? Refusal::sentences([$problem], 'consolidation')[0] ?? null : ['code' => $problem, 'en' => $gates[0], 'ar' => $gates[1]];
        }

        return array_values(array_filter($said));
    }
}
