<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce;

use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Said;
use Illuminate\Support\Facades\DB;

/** The countries that orders of these companies went to. */
final class Countries
{
    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{value: string, title: Said}>
     */
    public static function choices(array $companies): array
    {
        // From one country to the next along the index: there are a few of them among millions of orders.
        $found = DB::select(<<<'SQL'
            with recursive told as (
                select c.id, (select min(o.country) from fabric_orders o where o.legal_entity_id = c.id and o.country is not null) as country from unnest(?::bigint[]) as c (id)
                union all
                select t.id, (select min(o.country) from fabric_orders o where o.legal_entity_id = t.id and o.country > t.country) from told t where t.country is not null
            )
            select distinct country from told where country is not null order by country
            SQL, ['{'.implode(',', array_map(intval(...), $companies)).'}']);

        return array_map(static fn (object $one): array => ['value' => $one->country, 'title' => self::called($one->country)], $found);
    }

    public static function called(string $code): Said
    {
        $names = CountryCodes::names($code);

        return Said::of('enterprise_commerce.as_told', ['words' => ['en' => $names['name'], 'ar' => $names['name_ar']]]);
    }
}
