<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use Illuminate\Support\Facades\DB;

/**
 * Finding a business among an Odoo account's contacts by the number it is registered under.
 *
 * The one identifier two sets of books share. A name is spelt three ways and an address moves, so
 * neither is used, and a number that belongs to two companies identifies neither of them.
 */
final class RegistrationNumbers
{
    /** Without its spaces and dashes, which every ledger writes differently. Null when nothing is left. */
    public static function plain(?string $number): ?string
    {
        $plain = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $number));

        return $plain === '' ? null : $plain;
    }

    /**
     * The number each company of one Odoo account is recorded under, where it has one of its own.
     *
     * All of them are read, whichever the caller asks about: a number is shared whether or not
     * whoever is looking may open the other company that has it.
     *
     * @return array<int, string>
     */
    public static function ofCompanies(int $connectionId): array
    {
        $numbers = DB::table('companies')->where('odoo_connection_id', $connectionId)->orderBy('id')->pluck('vat', 'id')
            ->map(static fn (?string $vat): ?string => self::plain($vat))
            ->filter()->all();
        $times = array_count_values($numbers);

        return array_filter($numbers, static fn (string $number): bool => $times[$number] === 1);
    }

    /**
     * The contacts of one Odoo account that carry one of these numbers, with every contact under them.
     *
     * @param  list<string>  $numbers  already plain
     * @return array<string, list<int>> number => the contacts' Odoo ids
     */
    public static function contacts(int $connectionId, array $numbers): array
    {
        if ($numbers === []) {
            return [];
        }

        $contacts = array_fill_keys($numbers, []);
        $plain = static fn (string $as): string => "nullif(upper(regexp_replace(coalesce({$as}.vat, ''), '[^A-Za-z0-9]', '', 'g')), '')";
        // An address under a company has no number of its own and belongs to it all the same.
        $number = 'coalesce('.$plain('p').', '.$plain('h').')';

        $rows = DB::table('partners as p')
            ->leftJoin('partners as h', static fn ($join) => $join
                ->on('h.odoo_connection_id', '=', 'p.odoo_connection_id')
                ->on('h.odoo_id', '=', 'p.commercial_partner_odoo_id'))
            ->where('p.odoo_connection_id', $connectionId)
            ->whereNull('p.removed_at')
            ->whereIn(DB::raw($number), $numbers)
            ->orderBy('p.odoo_id')
            ->selectRaw("p.odoo_id, {$number} as number")
            ->get();

        foreach ($rows as $row) {
            $contacts[(string) $row->number][] = (int) $row->odoo_id;
        }

        return $contacts;
    }
}
