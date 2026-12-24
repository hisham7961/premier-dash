<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;
use App\Domain\Research\Reading\PlainWords;
use App\Domain\Support\Reading\Folded;
use DOMElement;
use DOMXPath;

/** The amounts of money in the tables of a page, each with the words of its row and its column. */
final class Tables
{
    private const MOST_ROWS = 200;

    private const MOST_TABLES = 20;

    private const IS_A_PRICE = '/\b(?:price|cost|fee|rate|per (?:month|year))s?\b|سعر|اسعار|ثمن|رسوم|شهريا|سنويا/iu';

    /** @param  string  $shown  the words of the page a reader sees: a cell that is not among them is left out */
    public static function read(DOMXPath $page, string $shown, Facts $facts): void
    {
        $shown = self::pressed($shown);

        foreach (array_slice(SchemaTree::elements($page, '//table[not(ancestor::table) and not(.//table)]'), 0, self::MOST_TABLES) as $table) {
            $rows = array_map(
                static fn (DOMElement $row): array => array_map(static fn (DOMElement $cell): string => (string) PlainWords::line($cell->textContent, 200), SchemaTree::elements($page, './th|./td', $row)),
                array_slice(SchemaTree::elements($page, './/tr', $table), 0, self::MOST_ROWS),
            );
            $heads = count($rows) > 1 && array_all($rows[0], static fn (string $cell): bool => Prices::inWords($cell) === null) ? array_shift($rows) : [];

            foreach ($rows as $cells) {
                // A row with cells put together no longer stands under its columns.
                self::row($cells, count($cells) === count($heads) ? $heads : [], $shown, $facts);
            }
        }
    }

    /**
     * @param  list<string>  $cells
     * @param  list<string>  $heads
     */
    private static function row(array $cells, array $heads, string $shown, Facts $facts): void
    {
        $name = $cells[0] ?? '';

        if (preg_match('/\p{L}{2}/u', $name) !== 1 || Prices::inWords($name) !== null || ! str_contains($shown, self::pressed($name))) {
            return;
        }

        foreach (array_slice($cells, 1, 20) as $at => $cell) {
            $head = $heads[$at + 1] ?? '';
            $read = $cell === '' || ! str_contains($shown, self::pressed($cell)) ? null : Prices::inWords($cell, self::currencyOver($head));

            if ($read !== null) {
                $isPrice = preg_match(self::IS_A_PRICE, Folded::text($head.' '.$name)) === 1;
                $facts->say($facts->newItem(), 'row', $name, $isPrice ? 'price' : 'amount', $cell, Observation::TABLE, [
                    ...$read, 'unit' => PlainWords::line($head, 40), 'excerpt' => $name.' | '.($head === '' ? '' : $head.': ').$cell,
                ]);
            }
        }
    }

    /** The currency a column names over itself: "Price (KWD)". */
    private static function currencyOver(string $head): ?string
    {
        $said = preg_match('/[(\[]([^()\[\]]{1,20})[)\]]/u', $head, $found) === 1 ? $found[1] : (preg_split('/\s+/u', trim($head)) ?: []);

        return Prices::currency(is_array($said) ? (string) end($said) : $said);
    }

    private static function pressed(string $words): string
    {
        return (string) preg_replace('/[\s\p{Z}]+/u', '', Folded::text($words));
    }
}
