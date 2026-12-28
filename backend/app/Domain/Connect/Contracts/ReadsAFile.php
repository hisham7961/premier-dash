<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** A format of statements that is no plain table. It reads and follows no link, runs nothing and knows no address. */
interface ReadsAFile
{
    /** @return iterable<int, array<string, mixed>> rows with the names of the format, by the line or place they stand at */
    public function rows(string $path): iterable;
}
