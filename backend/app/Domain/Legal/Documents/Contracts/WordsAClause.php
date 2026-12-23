<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Models\User;

/**
 * Asks a model to word one clause.
 *
 * What goes out is what kind of contract it is, what the clause is about and what somebody asked it to
 * say. No name, no amount, no day and no wording of the business goes with it, so what comes back has
 * open places where those belong.
 */
interface WordsAClause
{
    /**
     * Why no model can be asked at all just now, in both languages, or null where one can.
     *
     * @return array{en: string, ar: string}|null
     */
    public function whyNot(): ?array;

    public function word(ClauseAsked $asked, User $payer): ClauseWorded;
}
