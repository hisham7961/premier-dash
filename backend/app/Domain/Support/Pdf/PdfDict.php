<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/** What a dictionary of a PDF holds, by name and without the slash. */
final readonly class PdfDict
{
    /** @param  array<string, mixed>  $of */
    public function __construct(public array $of) {}
}
