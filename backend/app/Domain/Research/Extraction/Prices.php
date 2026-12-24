<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;
use App\Domain\Support\Reading\AmountsInText;
use App\Domain\Support\Reading\Folded;

/** A price as a page writes it: with the currency the page names, and only where it reads in one way. */
final class Prices
{
    /** Longer than any amount of money and its currency. */
    private const LONGEST = 80;

    /** The code of a currency, from its code or from a sign or a name only one currency has. */
    public static function currency(mixed $said): ?string
    {
        if (! is_string($said) || trim($said) === '' || mb_strlen($said) > self::LONGEST) {
            return null;
        }

        $one = self::single('1 '.(preg_match('/^\s*[a-z]{3}\s*$/i', $said) === 1 ? strtoupper(trim($said)) : $said));

        return $one !== null && $one['sure'] ? $one['currency'] : null;
    }

    /**
     * @param  bool  $mayBeFree  whether nought is a price here. For a product it is a field left empty
     * @return array{number: string, currency: string}|null
     */
    public static function of(mixed $price, mixed $currency, bool $mayBeFree = false): ?array
    {
        $currency = self::currency($currency);
        $written = is_float($price) ? rtrim(rtrim(number_format($price, 6, '.', ''), '0'), '.') : (is_int($price) || is_string($price) ? trim((string) $price) : '');

        if ($currency === null || $written === '' || mb_strlen($written) > self::LONGEST) {
            return null;
        }

        if (preg_match('/^0+(?:\.0+)?$/', $written) === 1) {
            return $mayBeFree ? ['number' => '0', 'currency' => $currency] : null;
        }

        // A number of a program reads in one way only, and is a price where it is no larger than one can be.
        if (! is_string($price)) {
            return preg_match('/^\d{1,15}(?:\.\d{1,6})?$/D', $written) === 1 ? ['number' => $written, 'currency' => $currency] : null;
        }

        // What a program is told is written with a point for the decimals. Three of them are also how a
        // thousand is written, which is asked below like any other text.
        if (preg_match('/^\d{1,15}(?:\.(?:\d{1,2}|\d{4,6}))?$/', $written) === 1) {
            return ['number' => $written, 'currency' => $currency];
        }

        $one = self::single(preg_match('/^[\d\s.,٠-٩٬٫،]+$/u', $written) === 1 ? $written.' '.$currency : $written);

        return $one !== null && $one['sure'] && $one['currency'] === $currency ? ['number' => $one['amount'], 'currency' => $currency] : null;
    }

    /** A price in words, as "12.500 د.ك", whose currency stands beside it or over its column. @return array{number: string, currency: string}|null */
    public static function inWords(string $words, ?string $column = null): ?array
    {
        if (mb_strlen($words) > self::LONGEST) {
            return null;
        }

        $one = self::single($words) ?? ($column !== null && preg_match('/^[\d\s.,٠-٩٬٫،]+$/u', trim($words)) === 1 ? self::single($words.' '.$column) : null);

        return $one !== null && $one['sure'] ? ['number' => $one['amount'], 'currency' => $one['currency']] : null;
    }

    /**
     * What a machine is told and what a reader sees are held against each other.
     *
     * @param  list<Fact>  $facts
     * @return list<Fact>
     */
    public static function heldAgainst(array $facts, string $shown): array
    {
        $seen = [];

        return array_map(static function (Fact $one) use (&$seen, $shown): Fact {
            if ($one->attribute !== 'price' || $one->number === null || ! in_array($one->method, [Observation::JSON_LD, Observation::MICRODATA, Observation::OPEN_GRAPH], true)) {
                return $one;
            }

            $seen[$one->currency] ??= array_column(array_filter(
                AmountsInText::in(Folded::of(mb_substr($shown, 0, 60_000)), $one->currency),
                static fn (array $amount): bool => $amount['currency'] === $one->currency,
            ), 'amount');

            return $seen[$one->currency] !== [] && ! array_any($seen[$one->currency], static fn (string $amount): bool => bccomp($amount, (string) $one->number, 6) === 0)
                ? $one->doubted(Observation::SHOWS_ANOTHER_PRICE) : $one;
        }, $facts);
    }

    /** @return array{amount: string, currency: string, at: int, length: int, sure: bool}|null */
    private static function single(string $words): ?array
    {
        $all = AmountsInText::in(Folded::of($words));

        return count($all) === 1 ? $all[0] : null;
    }
}
