<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Models\User;

/**
 * What of a finding's evidence one reader may see.
 *
 * Applied wherever evidence leaves the engine and not inside a check: a finding is stored once and
 * read by several people, and what each of them holds is only known when they ask.
 */
final class Evidence
{
    /**
     * What a later run recognises the record by. It means nothing to a reader, so no surface that
     * writes sentences for people is handed it.
     *
     * @var list<string>
     */
    public const INTERNAL = ['record_id', 'odoo_id', 'identity', 'months', 'party_odoo_id', 'other_company_id'];

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function shownTo(User $reader, array $row): array
    {
        $row['values'] = array_map(static function (array $fact) use ($reader): array {
            $needs = (array) ($fact['needs'] ?? []);
            unset($fact['needs']);

            foreach ($needs as $permission) {
                if (! $reader->hasPermission($permission)) {
                    return [...$fact, 'value' => null, 'withheld' => true];
                }
            }

            return [...$fact, 'withheld' => false];
        }, $row['values'] ?? []);

        return $row;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function allShownTo(User $reader, array $rows): array
    {
        return array_map(static fn (array $row): array => self::shownTo($reader, $row), $rows);
    }
}
