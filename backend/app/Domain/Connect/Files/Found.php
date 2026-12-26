<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Fabric\Contracts\Row;

/** What one line of a file came to: a row of a dataset, or why it is none. */
final readonly class Found
{
    private function __construct(public string $dataset, public int $line, public ?Row $row, public ?string $why = null, public ?string $field = null, public ?string $otherwise = null) {}

    /** @param  ?string  $otherwise  the number the same thing goes by where another file numbered it another way */
    public static function row(string $dataset, int $line, Row $row, ?string $otherwise = null): self
    {
        return new self($dataset, $line, $row, otherwise: $otherwise);
    }

    /** @param  string  $why  a word of `enterprise_files.lines` */
    public static function unread(string $dataset, int $line, string $why, ?string $field = null): self
    {
        return new self($dataset, $line, null, $why, $field);
    }
}
