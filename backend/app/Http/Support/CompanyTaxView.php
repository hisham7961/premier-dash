<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Tax\RecordedTax;
use App\Models\CompanyTaxSetting;
use App\Models\CompanyTaxSettingVersion;

/**
 * What stands beside a company's tax settings: what is on record whatever they say, and the
 * registrations it had before. Read by whoever may read the settings.
 */
final class CompanyTaxView
{
    /** @return array<string, mixed> */
    public static function beside(CompanyTaxSetting $settings): array
    {
        $company = (int) $settings->company_id;
        $found = RecordedTax::of($company);

        return [
            'registration_kind' => self::kindOf($settings),
            'on_record' => [...$found, ...Words::text(array_filter($found) === [] ? 'company_tax.nothing_on_record' : 'company_tax.stays')],
            'earlier_registrations' => array_map(static fn (array $one): array => [
                'kind' => TaxRecordKind::named(TaxRecordKind::INACTIVE_REGISTRATION), ...$one,
            ], CompanyTaxSettingVersion::registrationsBefore($company, $settings)),
        ];
    }

    /** @return array<string, string>|null nothing where nobody has said that it is registered */
    private static function kindOf(CompanyTaxSetting $settings): ?array
    {
        return $settings->registration_state !== CompanyTaxSetting::REGISTERED ? null : TaxRecordKind::named(
            $settings->registeredOn(BusinessTime::today()->toDateString()) ? TaxRecordKind::ACTIVE_REGISTRATION : TaxRecordKind::INACTIVE_REGISTRATION,
        );
    }
}
