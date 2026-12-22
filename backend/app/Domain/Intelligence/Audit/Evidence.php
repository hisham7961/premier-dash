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
    public const INTERNAL = ['record_id', 'odoo_id', 'identity', 'months', 'month_by_month', 'party_odoo_id', 'other_company_id'];

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function shownTo(User $reader, array $row): array
    {
        return self::opened($row, static fn (string $permission): bool => $reader->hasPermission($permission));
    }

    /**
     * For an answer that is nobody's in particular: whatever needs a permission stays shut.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function allShownToNobody(array $rows): array
    {
        return array_map(static fn (array $row): array => self::opened($row, static fn (): bool => false), $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function allShownTo(User $reader, array $rows): array
    {
        return array_map(static fn (array $row): array => self::shownTo($reader, $row), $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  callable(string): bool  $holds
     * @return array<string, mixed>
     */
    private static function opened(array $row, callable $holds): array
    {
        $row['values'] = array_map(static function (array $fact) use ($holds): array {
            $needs = (array) ($fact['needs'] ?? []);
            unset($fact['needs']);
            // Still marked for a reader who may see it, so that whoever writes it somewhere else (a
            // file, a model's prompt) knows it was opened for them and not for whoever reads that.
            $fact['restricted'] = $needs !== [];

            foreach ($needs as $permission) {
                if (! $holds($permission)) {
                    // Both languages of it: a value in words is written twice.
                    return [...array_diff_key($fact, ['value_ar' => true]), 'value' => null, 'withheld' => true];
                }
            }

            return [...$fact, 'withheld' => false];
        }, $row['values'] ?? []);

        return $row;
    }
}
