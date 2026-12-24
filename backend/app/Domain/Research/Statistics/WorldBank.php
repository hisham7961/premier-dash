<?php

declare(strict_types=1);

namespace App\Domain\Research\Statistics;

use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Extraction\Facts;
use App\Domain\Research\Observation;
use App\Domain\Research\Reading\KindOfFile;
use App\Domain\Research\Way\Address;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The open interface of the World Bank for its indicators: one address for a country and a series, no key.
 *
 * Built after its public description. An answer is a list of two parts: how much there is and when it was last
 * updated, and one row for each year. A year without a number is a year nobody has a number for, and is left out.
 */
final class WorldBank
{
    public const HOST = 'api.worldbank.org';

    public const NAME = 'World Bank';

    public const TERMS = 'https://www.worldbank.org/en/about/legal/terms-of-use-for-datasets';

    /** So many of the newest years are asked for. */
    private const YEARS = 15;

    /** By our name for it: the name of the series there, its unit, and its currency where it is money. */
    public const SERIES = [
        'population' => ['SP.POP.TOTL', 'count', null],
        'urban_share' => ['SP.URB.TOTL.IN.ZS', 'percent', null],
        'economy' => ['NY.GDP.MKTP.CD', 'money', 'USD'],
        'income_per_head' => ['NY.GDP.PCAP.CD', 'money', 'USD'],
        'economy_growth' => ['NY.GDP.MKTP.KD.ZG', 'percent', null],
        'inflation' => ['FP.CPI.TOTL.ZG', 'percent', null],
        'household_spending' => ['NE.CON.PRVT.CD', 'money', 'USD'],
        'internet_users' => ['IT.NET.USER.ZS', 'percent', null],
        'mobile_lines' => ['IT.CEL.SETS.P2', 'per_hundred', null],
        'logistics_index' => ['LP.LPI.OVRL.XQ', 'index', null],
    ];

    public static function address(string $series, string $country): string
    {
        return 'https://'.self::HOST.'/v2/country/'.strtoupper($country).'/indicator/'.self::SERIES[$series][0].'?format=json&mrv='.self::YEARS.'&per_page=100';
    }

    public static function speaksAt(Address $address): bool
    {
        return $address->host === self::HOST;
    }

    /** @return Extracted|null null where it is no answer of this interface */
    public static function read(string $text, int $excerptLength): ?Extracted
    {
        // The digits as they were sent. A number that went through a binary fraction is another number.
        $exact = (string) preg_replace('/("value"\s*:\s*)(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)(?=\s*[,}])/', '$1"$2"', $text);
        $said = json_decode($exact, true, 16);

        if (! is_array($said) || ! array_is_list($said) || ! is_array($said[0] ?? null) || (! is_array($said[1] ?? null) && ! array_key_exists(1, $said))) {
            return null;
        }

        $facts = new Facts($excerptLength, 'en');
        $updated = Facts::day($said[0]['lastupdated'] ?? null);

        foreach ($said[1] ?? [] as $row) {
            $year = is_array($row) ? (string) ($row['date'] ?? '') : '';
            $number = self::number($row['value'] ?? null);
            $series = $row['indicator']['id'] ?? null;

            if ($number === null || ! is_string($series) || preg_match('/^(19|20)\d{2}$/', $year) !== 1) {
                continue;
            }

            $of = array_find(self::SERIES, static fn (array $one): bool => $one[0] === $series);
            $place = (string) ($row['country']['id'] ?? '');
            $facts->say($facts->newItem(), 'statistic', trim($series.' '.($row['indicator']['value'] ?? '')), 'indicator', $number, Observation::SERIES, [
                'number' => $number, 'unit' => $of[1] ?? null, 'currency' => $of[2] ?? null, 'place' => preg_match('/^[A-Z]{2}$/', $place) === 1 ? $place : null,
                'happenedOn' => $year.'-12-31', 'publishedOn' => $updated, 'nature' => Observation::MEASUREMENT, 'excerpt' => $series.', '.$year.': '.$number,
            ]);
        }

        return new Extracted(KindOfFile::JSON, $text, $facts->all(), title: self::NAME, language: 'en', publishedOn: $updated);
    }

    /** A plain decimal, at most as many places as are kept. */
    private static function number(mixed $said): ?string
    {
        if (! is_string($said) || preg_match('/^-?\d{1,24}(?:\.\d{1,40})?(?:[eE][+-]?\d{1,2})?$/', $said) !== 1) {
            return null;
        }

        return (string) BigDecimal::of($said)->toScale(6, RoundingMode::HalfUp)->strippedOfTrailingZeros()->toBigDecimal();
    }
}
