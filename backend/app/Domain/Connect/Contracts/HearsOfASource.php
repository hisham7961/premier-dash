<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** Hears that a source is late, stands, changed its shape, lost its right or reads again, in the transaction in which it is written down. Under the tag `connect.hears`. */
interface HearsOfASource
{
    public const TAG = 'connect.hears';

    public function hear(SourceNews $news): void;
}
