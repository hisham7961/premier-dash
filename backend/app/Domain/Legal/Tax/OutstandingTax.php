<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What is still owed on one tax of one place for one period, from whoever works it out.
 *
 * Asked before a liability is taken off, so that no more is taken off than is there. It is told to whoever
 * takes it off, so it is withheld from somebody who may not see it: "more than is owed" said of one amount
 * after another is the amount.
 */
interface OutstandingTax
{
    /** @param  Book|int  $book  whose books it is owed on: a company's, or the entity's own */
    public function left(LegalEntity $entity, Book|int $book, int $jurisdictionId, string $tax, string $from, string $to, User $reader): Metric;

    /** All that was to be paid of it, before anything was: the tax with what was charged on it, less what was taken off. */
    public function inAll(LegalEntity $entity, Book|int $book, int $jurisdictionId, string $tax, string $from, string $to, User $reader): Metric;
}
