<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Models\LegalDocument;
use App\Models\LegalEntity;

/**
 * A model that proposes what the sentences of a contract promise, for whoever may let one read a contract at all. The words
 * of a contract are told to no model in this application, so nobody answers this until somebody binds it with a permission
 * and a budget of its own; what it says is thrown away where the sentence it names does not say it, and is a draft.
 */
interface ProposesTerms
{
    /** Why this contract is not told to a model, as a code, or null where it may be. */
    public function whyNot(LegalEntity $company, LegalDocument $paper): ?string;

    /**
     * @param  list<array{at: int, words: string}>  $sentences
     * @return list<array{at: int, kind: string, body: array<string, mixed>}>
     */
    public function propose(LegalEntity $company, array $sentences): array;
}
