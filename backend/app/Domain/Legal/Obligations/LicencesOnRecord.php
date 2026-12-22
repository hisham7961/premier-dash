<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\Statement;
use App\Models\LegalEntityFact;
use Illuminate\Support\Collection;

/**
 * The licences and certificates a company is on record as holding: said by a person or an authority,
 * and neither ended, replaced nor taken back. What a model read off a paper is not among them until
 * somebody has said so.
 */
final class LicencesOnRecord
{
    /** @return Collection<int, LegalEntityFact> */
    public static function heldBy(int $entityId, string $today): Collection
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->whereIn('fact_key', [LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE])
            ->authoritative()
            ->whereNull('withdrawn_at')
            ->whereNull('superseded_by_id')
            ->where(static fn ($open) => $open->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /** Its last day as somebody recorded it, or null where nobody did. */
    public static function endOf(LegalEntityFact $licence): ?string
    {
        $ends = is_array($licence->value) ? ($licence->value['expires_on'] ?? null) : null;

        return is_string($ends) && Statement::isDate($ends) ? $ends : null;
    }
}
