<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

/** One approved document, as a connector is given it. */
final readonly class FilingEnvelope
{
    /** @param  array<string, mixed>  $about  whose filing it is, for which period, on which form */
    public function __construct(
        public string $bytes,
        public string $format,
        public string $sha256,
        public array $about,
        // The same for every attempt to hand over the same document.
        public string $idempotencyKey,
    ) {}
}
