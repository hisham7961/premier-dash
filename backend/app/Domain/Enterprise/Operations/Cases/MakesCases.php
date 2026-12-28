<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Intelligence\Process\Event;
use App\Domain\Intelligence\Process\Template;
use App\Models\LegalEntity;

/**
 * Makes the cases of one process out of what is on record of it. It says what happened and when, by the columns a source or
 * a book filled in, and never that a step must have been there.
 */
interface MakesCases
{
    /** `order_to_cash`: lasting. */
    public function key(): string;

    /** How the process usually goes. Nobody agreed to it: no time is in it. */
    public function template(): Template;

    /** @return list<string> the rights a reader needs besides that of the area, because of what the cases are made of */
    public function needs(): array;

    /** @return list<string> as a view names what it rests on */
    public function datasets(): array;

    /** SQL that is true where the company has anything it could be made of at all: all processes are asked for together. */
    public function isThere(LegalEntity $company): string;

    /** So many records at the most, counted no further than asked. */
    public function atMost(LegalEntity $company, string $from, string $until, int $most): int;

    /** What is known before the cases are read, asked together. */
    public function ahead(LegalEntity $company, Template $template, string $from, string $until): Ahead;

    /**
     * All steps of a case together, with the cases that began or moved from one day until before another, and the older ones
     * that are still open.
     *
     * @return iterable<Event>
     */
    public function steps(LegalEntity $company, string $from, string $until, string $zone, Ahead $ahead): iterable;

    /** One word that is another one as soon as something moved that neither a source nor Odoo tells of. */
    public function mark(LegalEntity $company): string;
}
