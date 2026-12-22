<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

/** An object of a PDF that carries bytes: a page's drawing, a picture, a font. As stored, still packed. */
final readonly class PdfStream
{
    public function __construct(public PdfDict $dict, public string $raw) {}
}
