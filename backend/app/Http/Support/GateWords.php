<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Approvals\ApprovalWords;
use App\Models\Approval;
use Illuminate\Http\JsonResponse;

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

    /**
     * The whole refusal, in the shape every other one has.
     *
     * @param  list<string>  $problems
     * @param  string  $catalogue  the language file holding `not_saved` and `problems`
     * @param  string|null  $seen  the fingerprint they sent
     * @param  Approval|null  $asked  the request it was about, whose own fingerprint is put beside theirs
     */
    public static function refusal(array $problems, string $catalogue, ?string $seen = null, ?Approval $asked = null): JsonResponse
    {
        $refusal = response()->json([
            'message' => __($catalogue.'.not_saved', locale: 'en'),
            'message_ar' => __($catalogue.'.not_saved', locale: 'ar'),
            'problems' => array_values(array_unique($problems)),
            'details' => self::of($problems, $catalogue),
        ], in_array('not_permitted', $problems, true) ? 403 : 422);

        return WhoAsked::beside(BothDigests::beside($refusal, $seen, $asked?->payload_digest), $asked?->requester?->name);
    }
}
