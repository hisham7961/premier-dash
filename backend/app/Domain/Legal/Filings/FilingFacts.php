<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Legal\LegalRegistrationKind;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalFiling;

/**
 * What a form may ask about the entity and the period, and what is on record.
 */
final class FilingFacts
{
    /** The number an authority gave the entity under one kind of registration. */
    private const REGISTRATION = 'registration.';

    /** Those that are a day. The rest is written as words. */
    private const DAYS = ['entity.formation_date', 'period.from', 'period.to'];

    /** Those that are still what they were when their end is missing. The others are numbers, codes and days. */
    private const NAMES = ['entity.name', 'entity.name_ar'];

    /** @return array<string, array{label: string, label_ar: string}> */
    public static function catalogue(): array
    {
        return [
            'entity.name' => ['label' => 'Legal name', 'label_ar' => 'الاسم القانوني'],
            'entity.name_ar' => ['label' => 'Legal name in Arabic', 'label_ar' => 'الاسم القانوني بالعربية'],
            'entity.registration_number' => ['label' => 'Commercial registration number', 'label_ar' => 'رقم السجل التجاري'],
            'entity.tax_identification_number' => ['label' => 'Tax identification number', 'label_ar' => 'رقم التعريف الضريبي'],
            'entity.country' => ['label' => 'Country, as its two-letter code', 'label_ar' => 'الدولة برمزها من حرفين'],
            'entity.formation_date' => ['label' => 'Date of formation', 'label_ar' => 'تاريخ التأسيس'],
            'period.from' => ['label' => 'First day of the period', 'label_ar' => 'أول يوم في الفترة'],
            'period.to' => ['label' => 'Last day of the period', 'label_ar' => 'آخر يوم في الفترة'],
        ];
    }

    /** The type a field has that asks for it. */
    public static function typeOf(string $name): string
    {
        return in_array($name, self::DAYS, true) ? FormField::DATE : FormField::TEXT;
    }

    public static function isAName(?string $name): bool
    {
        return in_array($name, self::NAMES, true);
    }

    public static function has(string $name): bool
    {
        return array_key_exists($name, self::catalogue())
            || preg_match('/^registration\.[a-z][a-z0-9_]{1,31}$/', $name) === 1;
    }

    /** Whether it is a number a tax authority gave the entity, which not every reader of a return may have. */
    public static function isATaxNumber(?string $name): bool
    {
        return $name === 'entity.tax_identification_number'
            || ($name !== null && str_starts_with($name, self::REGISTRATION) && LegalRegistrationKind::isTax(substr($name, strlen(self::REGISTRATION))));
    }

    /** What is on record, or null. */
    public static function value(string $name, LegalFiling $filing): ?string
    {
        /** @var LegalEntity $entity */
        $entity = $filing->legalEntity;

        $value = match ($name) {
            'entity.name' => $entity->name,
            'entity.name_ar' => $entity->name_ar,
            'entity.registration_number' => $entity->registration_number,
            'entity.tax_identification_number' => $entity->tax_identification_number,
            'entity.country' => $entity->country_code,
            'entity.formation_date' => $entity->formation_date?->toDateString(),
            'period.from' => $filing->period_from->toDateString(),
            'period.to' => $filing->period_to->toDateString(),
            default => str_starts_with($name, self::REGISTRATION)
                ? self::registration($filing, substr($name, strlen(self::REGISTRATION)))
                : null,
        };

        $value = $value === null ? '' : trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** The number in force on the last day of the period, at this authority or in its jurisdiction. */
    private static function registration(LegalFiling $filing, string $kind): ?string
    {
        $day = $filing->period_to->toDateString();

        return LegalEntityRegistration::query()
            ->where('legal_entity_id', '=', $filing->legal_entity_id)
            ->where('kind', '=', $kind)
            ->where(static fn ($at) => $at
                ->where('authority_id', '=', $filing->authority_id)
                ->orWhere(static fn ($in) => $in->whereNull('authority_id')->where('jurisdiction_id', '=', $filing->jurisdiction_id)))
            ->where(static fn ($on) => $on->whereNull('effective_from')->orWhere('effective_from', '<=', $day))
            ->where(static fn ($on) => $on->whereNull('effective_to')->orWhere('effective_to', '>=', $day))
            ->whereNotNull('number')
            ->orderByRaw('authority_id is null')
            ->orderByDesc('effective_from')
            ->value('number');
    }
}
