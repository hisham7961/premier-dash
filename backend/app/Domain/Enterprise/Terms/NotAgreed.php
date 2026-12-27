<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use RuntimeException;

/** Why something about a term cannot be done: codes of `enterprise_terms.problems`. */
final class NotAgreed extends RuntimeException
{
    /** Somebody or something was there first, and the page has to be read again. */
    public const array IN_THE_WAY = ['changed_meanwhile', 'waits_for_an_answer', 'not_a_draft', 'not_in_force', 'taken_back_already'];

    /** @param  non-empty-list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(', ', $problems));
    }

    public function status(): int
    {
        return array_intersect($this->problems, self::IN_THE_WAY) === [] ? 422 : 409;
    }
}
