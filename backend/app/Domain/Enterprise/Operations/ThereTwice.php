<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\CompanyAuthority;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/** What seems to be there twice. Each is a question for somebody who knows: two of a kind can be meant. */
final class ThereTwice
{
    public const TOOL = 'tool';

    public const SUPPLIER = 'supplier';

    public const STEP = 'step';

    /** So many of the cases have to do a step again before it is asked about. */
    private const WORTH = 10;

    /**
     * Suppliers with one tax number, or with one name, twice in the same books.
     *
     * @return list<array{by: 'number'|'name', name: string, many: int}>
     */
    public static function suppliers(LegalEntity $company, int $most = 50): array
    {
        $books = CompanyAuthority::companiesBehind((int) $company->id);

        if ($books === []) {
            return [];
        }

        $in = implode(',', array_map(intval(...), $books));
        $its = "from partners p where p.odoo_connection_id in (select odoo_connection_id from companies where id in ({$in})) and (p.company_id is null or p.company_id in ({$in})) and p.is_supplier and p.active and p.removed_at is null and p.parent_odoo_id is null";
        $number = "nullif(regexp_replace(upper(p.vat), '[^A-Z0-9]', '', 'g'), '')";
        $name = "nullif(regexp_replace(lower(p.name), '[^[:alnum:]]+', '', 'g'), '')";
        $found = DB::select("select 'number' as by, min(p.name) as name, count(*) as many {$its} and {$number} is not null group by p.odoo_connection_id, {$number} having count(*) > 1
            union all select 'name', min(p.name), count(*) {$its} and {$name} is not null group by p.odoo_connection_id, {$name} having count(*) > 1 and count(distinct {$number}) <= 1 and count({$number}) < count(*) order by 3 desc, 2 limit {$most}");

        return array_map(static fn (object $one): array => ['by' => $one->by, 'name' => $one->name, 'many' => (int) $one->many], $found);
    }

    /**
     * Steps that one case did more than once, where a case is not said to do them again.
     *
     * @return list<array{step: string, times: int, cases: int}>
     */
    public static function steps(LookedAt $look): array
    {
        if ($look->mined === null || $look->mined->cases() < WhatStandsOut::LEAST) {
            return [];
        }

        $found = array_filter($look->mined->told['activities'], static fn (array $one): bool => ! in_array($one['key'], $look->template->repeats, true) && ($one['number'] - $one['cases']) * 100 >= $one['cases'] * self::WORTH && ! str_starts_with($one['key'], '+'));

        return array_values(array_map(static fn (array $one): array => ['step' => $one['key'], 'times' => $one['number'], 'cases' => $one['cases']], $found));
    }
}
