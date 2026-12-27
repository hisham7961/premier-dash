<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

/**
 * Which bills of the way a term of delivery leaves to the seller. A bill of such a kind is no mistake by itself, for two
 * can agree otherwise: it is something to ask about, and it is counted as it was billed.
 */
final class Terms
{
    private const FREIGHT = ['CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DAT', 'DDP'];

    private const INSURANCE = ['CIF', 'CIP'];

    private const DUTY = ['DDP'];

    /** @return list<string> kinds of bill the seller bears; none where the term is not known */
    public static function ofTheSeller(?string $term): array
    {
        $term = strtoupper(substr(trim((string) $term), 0, 3));

        return array_keys(array_filter(['freight' => in_array($term, self::FREIGHT, true), 'insurance' => in_array($term, self::INSURANCE, true), 'duty' => in_array($term, self::DUTY, true)]));
    }
}
