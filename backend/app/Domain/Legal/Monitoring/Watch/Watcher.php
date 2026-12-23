<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

/** Looks at one subject, for one entity. It reads, and writes nothing anywhere. */
interface Watcher
{
    /** Said of a company that is not on Odoo: an entry of its own is an account, a day and an amount. */
    public const NO_DOCUMENTS = 'its_entries_name_no_document';

    /** It has neither a company on Odoo nor an entry of its own. */
    public const NO_BOOKS = 'there_are_no_books_to_read';

    public function subject(): string;

    public function look(Look $at): Sightings;
}
