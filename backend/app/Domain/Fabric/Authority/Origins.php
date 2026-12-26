<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

use Illuminate\Support\Facades\DB;

/** What the origins of a decision are called today: `source:12` and `odoo:3`, of one company. */
final class Origins
{
    /**
     * @param  list<string>  $origins
     * @return array<string, string>
     */
    public static function names(int $company, array $origins): array
    {
        $ids = static fn (string $kind): array => array_values(array_map(static fn (string $one): int => (int) substr($one, strlen($kind)), array_filter($origins, static fn (string $one): bool => str_starts_with($one, $kind))));
        $sources = DB::table('connect_sources')->where('legal_entity_id', $company)->whereIn('id', $ids('source:'))->pluck('name', 'id')->all();
        $accounts = DB::table('odoo_connections')->whereIn('id', array_intersect($ids('odoo:'), Authorities::booksOf($company)))->pluck('name', 'id')->all();
        $names = [];

        foreach ($origins as $one) {
            [$kind, $id] = [...explode(':', $one, 2), ''];
            $name = ($kind === 'source' ? $sources : $accounts)[(int) $id] ?? null;
            $name === null || $names[$one] = (string) $name;
        }

        return $names;
    }

    /**
     * @param  list<string>  $origins
     * @return ?array{en: string, ar: string}
     */
    public static function named(int $company, array $origins): ?array
    {
        $names = self::names($company, $origins);

        return $names === [] ? null : ['en' => implode(', ', $names), 'ar' => implode('، ', $names)];
    }
}
