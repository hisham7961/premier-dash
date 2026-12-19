<?php

declare(strict_types=1);

namespace App\Domain\Sync\Support;

/**
 * Odoo returns a country's NAME in a many2one label, not its ISO code.
 *
 * Rather than guess a code from a name, we map the countries this business trades with and
 * return null for anything else — a wrong country code would quietly mis-segment reports.
 * The list is extended from the live database during discovery.
 */
final class CountryCodes
{
    private const MAP = [
        'kuwait' => 'KW',
        'united arab emirates' => 'AE',
        'saudi arabia' => 'SA',
        'qatar' => 'QA',
        'bahrain' => 'BH',
        'oman' => 'OM',
        'jordan' => 'JO',
        'lebanon' => 'LB',
        'egypt' => 'EG',
        'iraq' => 'IQ',
        'yemen' => 'YE',
        'syria' => 'SY',
        'turkey' => 'TR',
        'india' => 'IN',
        'pakistan' => 'PK',
        'bangladesh' => 'BD',
        'china' => 'CN',
        'united states' => 'US',
        'united states of america' => 'US',
        'united kingdom' => 'GB',
        'germany' => 'DE',
        'france' => 'FR',
        'italy' => 'IT',
        'spain' => 'ES',
        'netherlands' => 'NL',
        'belgium' => 'BE',
        'switzerland' => 'CH',
        'ireland' => 'IE',
        'poland' => 'PL',
        'japan' => 'JP',
        'south korea' => 'KR',
        'korea, republic of' => 'KR',
        'singapore' => 'SG',
        'malaysia' => 'MY',
        'indonesia' => 'ID',
        'thailand' => 'TH',
        'australia' => 'AU',
        'new zealand' => 'NZ',
        'canada' => 'CA',
        'brazil' => 'BR',
        'south africa' => 'ZA',
        'morocco' => 'MA',
        'tunisia' => 'TN',
        'algeria' => 'DZ',
        'libya' => 'LY',
        'sudan' => 'SD',
    ];

    public static function fromName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $key = mb_strtolower(trim($name));

        if (isset(self::MAP[$key])) {
            return self::MAP[$key];
        }

        // Already an ISO code?
        if (preg_match('/^[A-Za-z]{2}$/', trim($name)) === 1) {
            return strtoupper(trim($name));
        }

        return null;
    }
}
