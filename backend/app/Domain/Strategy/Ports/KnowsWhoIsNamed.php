<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\LegalEntity;

/**
 * Whether words name somebody the company has on record beside its customers and suppliers: who works for it, who
 * owns and runs it, and who is on the other side of its contracts, papers and cases.
 *
 * Yes or no comes out, and neither who it is nor where the name stands. It is asked over everything on record, also
 * over what whoever asks may not open: a name they do not know leaves no better for it.
 */
interface KnowsWhoIsNamed
{
    /**
     * In words somebody typed.
     *
     * @param  string  $text  as `NameInText` folds it
     * @param  list<string>  $open  names that may be said, and with them whatever is inside them, folded
     * @param  list<string>  $common  words everybody uses, which are the name of nobody where they stand alone
     */
    public function isNamedIn(LegalEntity $company, string $text, array $open = [], array $common = []): bool;

    /**
     * In the address of a page, which its owner gave it. Companies are found under their own name there, and people are not.
     *
     * @param  string  $text  as `NameInText` folds it
     * @param  list<string>  $open
     */
    public function isAPersonNamedIn(LegalEntity $company, string $text, array $open = []): bool;
}
