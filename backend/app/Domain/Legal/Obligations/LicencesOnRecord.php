<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\Statement;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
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

    /**
     * Every one there has been, replaced or not. What was taken off the record was never held.
     *
     * @return Collection<int, LegalEntityFact>
     */
    public static function everHeldBy(int $entityId): Collection
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->whereIn('fact_key', [LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE])
            ->authoritative()
            ->whereNull('withdrawn_at')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /** Its last day as somebody recorded it, or null where nobody did. */
    public static function endOf(LegalEntityFact $licence): ?string
    {
        return self::dayIn($licence, 'expires_on');
    }

    /** The day it was issued as somebody recorded it, or null where nobody did. */
    public static function beginOf(LegalEntityFact $licence): ?string
    {
        return self::dayIn($licence, 'issued_on');
    }

    /**
     * What tells one licence from another, so that writing the same one down twice is one licence.
     *
     * A model holds no opinion here and neither does a likeness of names: every part has to be the
     * same but for how it was spaced or capitalised.
     */
    public static function says(LegalEntityFact $licence): string
    {
        return implode('|', [$licence->fact_key, ...array_map(
            static fn (string $field): string => self::plain($licence->value[$field] ?? ''),
            ['label', 'number', 'authority', 'jurisdiction_code', 'issued_on', 'expires_on'],
        )]);
    }

    public static function plain(mixed $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', is_scalar($text) ? (string) $text : '')));
    }

    /** Where it is held: the place it names, or the company's own. Null where neither is on record. */
    public static function placeOf(LegalEntityFact $licence, LegalEntity $entity): ?int
    {
        $code = $licence->value['jurisdiction_code'] ?? null;
        $named = is_string($code) && $code !== '' ? Jurisdiction::query()->where('code', $code)->value('id') : null;

        return $named === null ? ($entity->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id) : (int) $named;
    }

    private static function dayIn(LegalEntityFact $licence, string $field): ?string
    {
        $day = is_array($licence->value) ? ($licence->value[$field] ?? null) : null;

        return is_string($day) && Statement::isDate($day) ? $day : null;
    }
}
