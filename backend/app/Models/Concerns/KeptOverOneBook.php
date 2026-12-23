<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Access\Book;

/**
 * A record of one set of books that need not be an Odoo company's.
 *
 * With a company it is read by whoever holds that company, as before. Without one it is of the own
 * books of the legal entity it names, and is read by whoever holds that entity: the same fail-closed
 * rule for a company that is not on Odoo. The database refuses a row that names neither.
 */
trait KeptOverOneBook
{
    /** What the scope reads where a row names no company. */
    public function ownBooksColumn(): string
    {
        return 'legal_entity_id';
    }

    public function book(): Book
    {
        return Book::on($this);
    }
}
