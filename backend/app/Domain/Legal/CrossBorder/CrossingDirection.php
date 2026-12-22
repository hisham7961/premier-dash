<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\Rules\RecordAttribute;

/**
 * Whether something came in, went out, or stayed, seen from the entity's own country.
 *
 * Goods are where they are, so they are read from the place they left and the place they arrived.
 * A service is supplied by one party to another, so it is read from the two of them. Where the
 * country that decides it was never recorded the answer is undetermined: a customer with a foreign
 * address may have collected the goods from the shop.
 *
 * Written twice, once for a row and once for a query over thousands, and a test puts every
 * combination to both.
 */
final class CrossingDirection
{
    /** The two countries that decide it, by what was supplied. */
    private const DECIDED_BY = [
        CrossBorderVocabulary::GOODS => [RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY],
        CrossBorderVocabulary::SERVICE => [RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY],
        CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED => [RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY],
        CrossBorderVocabulary::DATA_TRANSFER => [RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY],
    ];

    /**
     * @param  string|null  $moves  a kind of supply, or `data_transfer`
     * @param  array<string, mixed>  $values  keyed by `RecordAttribute`
     */
    public static function of(?string $moves, array $values, ?string $home): string
    {
        [$from, $to] = array_map(
            static fn (?string $field): ?string => $field === null ? null : ($values[$field] ?? null),
            self::DECIDED_BY[$moves] ?? [null, null],
        );

        return match (true) {
            $from === null || $to === null => CrossBorderVocabulary::UNDETERMINED_DIRECTION,
            $from === $to => CrossBorderVocabulary::DOMESTIC,
            $from === $home => CrossBorderVocabulary::EXPORT,
            $to === $home => CrossBorderVocabulary::IMPORT,
            default => CrossBorderVocabulary::BETWEEN_OTHER_COUNTRIES,
        };
    }

    /**
     * What has to be recorded before the direction is known.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public static function missing(?string $moves, array $values): array
    {
        if (! isset(self::DECIDED_BY[$moves])) {
            return [RecordAttribute::SUPPLY_KIND];
        }

        return array_values(array_filter(
            self::DECIDED_BY[$moves],
            static fn (string $field): bool => ($values[$field] ?? null) === null,
        ));
    }

    /**
     * The same answer as a column of a query. Every argument is an expression of ours, never input.
     *
     * @param  array<string, string>  $columns  keyed by `RecordAttribute`
     * @param  string  $home  the placeholder the entity's own country is bound to, twice
     */
    public static function sql(string $moves, array $columns, string $home): string
    {
        $goods = "'".CrossBorderVocabulary::GOODS."'";
        $from = "CASE WHEN {$moves} = {$goods} THEN {$columns[RecordAttribute::DISPATCH_COUNTRY]}
            WHEN {$moves} IS NOT NULL THEN {$columns[RecordAttribute::SUPPLIER_COUNTRY]} END";
        $to = "CASE WHEN {$moves} = {$goods} THEN {$columns[RecordAttribute::DESTINATION_COUNTRY]}
            WHEN {$moves} IS NOT NULL THEN {$columns[RecordAttribute::CUSTOMER_COUNTRY]} END";

        return "CASE WHEN ({$from}) IS NULL OR ({$to}) IS NULL THEN '".CrossBorderVocabulary::UNDETERMINED_DIRECTION."'
            WHEN ({$from}) = ({$to}) THEN '".CrossBorderVocabulary::DOMESTIC."'
            WHEN ({$from}) = {$home} THEN '".CrossBorderVocabulary::EXPORT."'
            WHEN ({$to}) = {$home} THEN '".CrossBorderVocabulary::IMPORT."'
            ELSE '".CrossBorderVocabulary::BETWEEN_OTHER_COUNTRIES."' END";
    }
}
