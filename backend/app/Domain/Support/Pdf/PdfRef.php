<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/** A place in a PDF that says "the object with this number". */
final readonly class PdfRef
{
    public function __construct(public int $number) {}
}
