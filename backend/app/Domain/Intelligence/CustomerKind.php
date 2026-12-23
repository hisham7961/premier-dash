<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

/**
 * Whether a customer is a business or an individual, from what Odoo holds about them.
 *
 * Somebody marked as a company is a business. Somebody marked as a person, with a country and no tax
 * number, is an individual. Of anybody else the books do not say. A person who holds a tax number may
 * well be in business, and a contact with neither a country nor a tax number was never described at
 * all. Those are counted as not known, and never put with one side or the other.
 */
final class CustomerKind
{
    public const BUSINESS = 'business';

    public const INDIVIDUAL = 'individual';

    public const NOT_KNOWN = 'not_known';

    /** @var list<string> */
    public const ALL = [self::BUSINESS, self::INDIVIDUAL, self::NOT_KNOWN];

    public static function of(bool $isCompany, ?string $taxNumber, ?string $country): string
    {
        return match (true) {
            $isCompany => self::BUSINESS,
            trim((string) $taxNumber) !== '' || trim((string) $country) === '' => self::NOT_KNOWN,
            default => self::INDIVIDUAL,
        };
    }

    /** The same as SQL, read off a row of `partners` under an alias this code gave it. */
    public static function sql(string $partner): string
    {
        return "case when {$partner}.is_company then '".self::BUSINESS."'"
            ." when {$partner}.odoo_id is null or coalesce(trim({$partner}.vat), '') <> '' or coalesce(trim({$partner}.country_code), '') = '' then '".self::NOT_KNOWN."'"
            ." else '".self::INDIVIDUAL."' end";
    }

    public static function label(string $kind): string
    {
        return match ($kind) {
            self::BUSINESS => 'Business',
            self::INDIVIDUAL => 'Individual',
            default => 'Not known',
        };
    }

    public static function labelAr(string $kind): string
    {
        return match ($kind) {
            self::BUSINESS => 'منشأة',
            self::INDIVIDUAL => 'فرد',
            default => 'غير معروف',
        };
    }
}
