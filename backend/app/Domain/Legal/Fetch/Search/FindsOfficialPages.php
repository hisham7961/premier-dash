<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Models\User;

/**
 * Looks on the web for where the law of a place on one subject is published, through a model whose
 * provider searches.
 *
 * It is told a place, a subject and a language, and there is nowhere to tell it anything else. What comes
 * back is what the search returned and what the model says of it. Nothing of it was opened here.
 */
interface FindsOfficialPages
{
    /** What is missing before anything can be searched for, as one of the codes of {@see PagesFound}, or null. */
    public function whyNot(): ?string;

    /**
     * @param  string|null  $language  the code of the language the law is looked for in, or null for whatever it is published in
     * @param  string  $purpose  what the money is spent on, as the ledger of the assistant has it
     */
    public function find(string $place, string $subject, ?string $language, User $payer, string $purpose): PagesFound;
}
