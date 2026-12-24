<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Models\User;

/**
 * Puts one part of an official text before a model and brings back the rules it proposes.
 *
 * What comes back is a suggestion and nothing else. Whether its passage stands in the text, whether it
 * is a rule at all and where it is written are decided here, by the same checks a person's draft meets.
 */
interface DraftsFromLaw
{
    /**
     * Why no model can be asked at all just now, in both languages, or null where one can.
     *
     * @return array{en: string, ar: string}|null
     */
    public function whyNot(): ?array;

    /** Whether a limit over what models may cost applies to this person. No model is asked without one. */
    public function canBePaidForBy(User $payer): bool;

    /** @param  string  $purpose  what the money is spent on, as the ledger of the assistant has it */
    public function from(PartOfALaw $part, User $payer, string $purpose): DraftsRead;
}
