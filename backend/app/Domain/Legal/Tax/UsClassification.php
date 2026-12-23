<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;

/**
 * How the United States taxes an entity federally, which its legal form does not say.
 *
 * Two companies of one form, from one state, may be classified differently, and what each has to
 * file follows the classification and who owns it. So this is a dated fact somebody records with
 * what it rests on, and nothing works it out from "LLC". Which form a classification calls for is
 * an approved rule's to say and is not here.
 */
final class UsClassification
{
    public const C_CORPORATION = 'us_c_corporation';

    public const S_CORPORATION = 'us_s_corporation';

    public const PARTNERSHIP = 'us_partnership';

    public const DISREGARDED = 'us_disregarded_single_member';

    public const FOREIGN_OWNED_DISREGARDED = 'us_disregarded_foreign_owned';

    /** @var list<string> */
    public const ALL = [
        self::C_CORPORATION, self::S_CORPORATION, self::PARTNERSHIP, self::DISREGARDED, self::FOREIGN_OWNED_DISREGARDED,
    ];

    /** Where on the register of countries a classification of this kind is given. */
    public const COUNTRY = 'US';

    /** Asked of a company of that country and of no other. The screens are told, and compare no country. */
    public static function isAskedOf(LegalEntity $entity): bool
    {
        return strtoupper((string) $entity->country_code) === self::COUNTRY;
    }

    public static function valid(string $classification): bool
    {
        return in_array($classification, self::ALL, true);
    }

    public static function label(string $classification): string
    {
        return match ($classification) {
            self::C_CORPORATION => 'C corporation',
            self::S_CORPORATION => 'S corporation',
            self::PARTNERSHIP => 'Partnership',
            self::DISREGARDED => 'Disregarded entity with one member',
            self::FOREIGN_OWNED_DISREGARDED => 'Foreign-owned disregarded entity',
            default => 'Not a classification on the list',
        };
    }

    public static function labelAr(string $classification): string
    {
        return match ($classification) {
            self::C_CORPORATION => 'شركة مساهمة خاضعة لضريبة الشركات (C)',
            self::S_CORPORATION => 'شركة مساهمة تنتقل ضريبتها إلى المساهمين (S)',
            self::PARTNERSHIP => 'شركة تضامن',
            self::DISREGARDED => 'كيان بعضو واحد لا يُنظر إليه منفصلاً عن مالكه',
            self::FOREIGN_OWNED_DISREGARDED => 'كيان مملوك لأجنبي لا يُنظر إليه منفصلاً عن مالكه',
            default => 'تصنيف غير موجود في القائمة',
        };
    }

    /**
     * What is on record about an entity's classification on a day, and whether anybody checked it.
     *
     * Null where nothing is. That is the answer for every entity nobody has classified, a US one
     * included, and it is never filled in from the form of the company.
     *
     * @return array{classification: string, known: bool, label: string, label_ar: string, basis: string|null, verified: bool, fact_id: int, since: string}|null
     */
    public static function of(LegalEntity $entity, CarbonImmutable $on): ?array
    {
        $fact = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->where('fact_key', LegalFactKey::TAX_CLASSIFICATION)
            // Not `current()`: a replaced record is closed by its dates, and it is still the answer for
            // a day it covered.
            ->authoritative()->effectiveOn($on)
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            ->first(static fn (LegalEntityFact $row): bool => strtoupper((string) ($row->value['jurisdiction_code'] ?? '')) === self::COUNTRY);

        if (! $fact instanceof LegalEntityFact) {
            return null;
        }

        $said = (string) ($fact->value['classification'] ?? '');

        return [
            'classification' => $said,
            'known' => self::valid($said),
            'label' => self::label($said),
            'label_ar' => self::labelAr($said),
            'basis' => isset($fact->value['basis']) ? (string) $fact->value['basis'] : null,
            'verified' => $fact->provenance === LegalFactKey::VERIFIED,
            'fact_id' => (int) $fact->id,
            'since' => $fact->effective_from->toDateString(),
        ];
    }
}
