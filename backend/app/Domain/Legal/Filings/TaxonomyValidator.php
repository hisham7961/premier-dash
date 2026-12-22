<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalTaxonomy;

/**
 * A maintained validator, where this installation has one.
 *
 * Only its word makes a document valid. Where there is none the document has not been validated,
 * and says so.
 */
interface TaxonomyValidator
{
    /**
     * @param  string  $bytes  the document as it was written
     * @param  string  $format  xbrl or ixbrl
     * @return array{validator: string, version: string, findings: list<array{rule: string, message: string, message_ar: string}>}|null null where nothing could be checked
     */
    public function check(string $bytes, string $format, LegalTaxonomy $taxonomy): ?array;
}
