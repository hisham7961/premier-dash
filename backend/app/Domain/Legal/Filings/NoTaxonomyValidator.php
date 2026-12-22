<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalTaxonomy;

/** This installation has none. */
final class NoTaxonomyValidator implements TaxonomyValidator
{
    public function check(string $bytes, string $format, LegalTaxonomy $taxonomy): ?array
    {
        return null;
    }
}
