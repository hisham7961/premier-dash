<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Approvals\ApprovalWords;

/**
 * Why a decision was refused: in the gate's own words where the gate refused it, and in those of the page
 * it was asked on where the module behind that page did.
 */
final class GateWords
{
    /**
     * @param  list<string>  $problems
     * @param  string  $catalogue  the language file holding `problems`
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function of(array $problems, string $catalogue): array
    {
        $said = [];

        foreach (array_unique($problems) as $problem) {
            $gates = ApprovalWords::SENTENCES[$problem] ?? null;
            $said[] = $gates === null ? Refusal::sentences([$problem], $catalogue)[0] ?? null : ['code' => $problem, 'en' => $gates[0], 'ar' => $gates[1]];
        }

        return array_values(array_filter($said));
    }
}
