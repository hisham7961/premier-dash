<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;

/**
 * What a study asks, field by field, as it stands beside a remark that rests on it.
 *
 * A remark about a company nobody has formed has no file to point at. What it rests on is what the
 * author of the study said about the company, and a reader has to see which part of that.
 */
final class AskedFor
{
    /**
     * @param  list<string>  $fields  by the names a study keeps them under, in the order they are read
     * @param  array<string, array{en: string, ar: string}>  $called  what the activities are called, by code
     * @return list<array{kind: string, field: string, label: string, label_ar: string, says: string, says_ar: string}> without those the study leaves open
     */
    public static function in(ExpansionProfile $profile, array $fields, string $currency, array $called = []): array
    {
        $asked = [];

        foreach (array_unique($fields) as $field) {
            $says = self::says($profile, $field, $currency, $called);

            if ($says !== null) {
                $asked[] = [
                    'kind' => 'asked',
                    'field' => $field,
                    'label' => (string) __('legal_studies.asked.'.$field, [], 'en'),
                    'label_ar' => (string) __('legal_studies.asked.'.$field, [], 'ar'),
                    'says' => $says['en'],
                    'says_ar' => $says['ar'],
                ];
            }
        }

        return $asked;
    }

    /** A share as a person writes it: 49%, not 49.0000%. */
    public static function percent(string|BigDecimal $share): string
    {
        return BigDecimal::of($share)->strippedOfTrailingZeros().'%';
    }

    /**
     * Countries by name, in one sentence.
     *
     * @param  list<string>  $codes
     * @return array{en: string, ar: string}
     */
    public static function countries(array $codes): array
    {
        return ActivityNames::listed(array_map(static function (string $code): array {
            $place = Places::named($code);

            return ['en' => $place['name'], 'ar' => $place['name_ar']];
        }, $codes));
    }

    /**
     * @param  array<string, array{en: string, ar: string}>  $called
     * @return array{en: string, ar: string}|null
     */
    private static function says(ExpansionProfile $profile, string $field, string $currency, array $called): ?array
    {
        $yes = static fn (bool $asked): ?array => $asked ? self::word('yes') : null;

        return match ($field) {
            'activities' => $profile->activities === [] ? null : ActivityNames::listed(ActivityNames::among($called, $profile->activities)),
            'target_markets' => $profile->targetMarkets === [] ? null : self::countries($profile->targetMarkets),
            'owner_nationalities' => $profile->ownerNationalities === [] ? null : self::countries($profile->ownerNationalities),
            'intended_ownership_percent' => self::both(self::percent($profile->intendedOwnershipPercent)),
            'residence_needed' => $yes($profile->residenceNeeded),
            'premises_needed' => $yes($profile->premisesNeeded),
            'warehousing_needed' => $yes($profile->warehousingNeeded),
            'headcount' => $profile->headcount === null ? null : self::both((string) $profile->headcount),
            'turnover_band' => $profile->turnoverBandLow === null ? null : self::word('between', [
                'low' => Figures::inline(Figures::money($profile->turnoverBandLow, $currency)),
                'high' => Figures::inline(Figures::money((string) $profile->turnoverBandHigh, $currency)),
            ]),
            'reporting_currency' => self::both($currency),
        };
    }

    /**
     * @param  array<string, string|null>  $with
     * @return array{en: string, ar: string}
     */
    private static function word(string $key, array $with = []): array
    {
        return ['en' => (string) __('legal_studies.'.$key, $with, 'en'), 'ar' => (string) __('legal_studies.'.$key, $with, 'ar')];
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $said): array
    {
        return ['en' => $said, 'ar' => $said];
    }
}
