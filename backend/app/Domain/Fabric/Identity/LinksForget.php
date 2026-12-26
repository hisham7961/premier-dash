<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Domain\Fabric\Contracts\ForgetsAPerson;
use Illuminate\Support\Facades\DB;

/**
 * The links between customers forget a person: their digests give way, and so does the number they have in Odoo, or they
 * could be found by it. What was asked and refused about them goes as well.
 */
final class LinksForget implements ForgetsAPerson
{
    public function forget(int $company, array $digests, string $instead): int
    {
        // A look of the rules that began before it is over by then, and the next one sees what is left.
        Turn::forTheRules($company, 'customer');
        $these = '{'.implode(',', $digests).'}';
        $things = DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('kind', 'customer')->whereRaw('key = any(?::text[])', [$these])->distinct()->pluck('fabric_entity_id')->all();

        if ($things === []) {
            return 0;
        }

        $met = DB::update(<<<'SQL'
            with theirs as (
                select l.id from fabric_entity_links l
                where l.legal_entity_id = ? and l.kind = 'customer' and (l.key = any(?::text[]) or (l.connect_source_id is null and l.fabric_entity_id = any(?::bigint[])))
            )
            update fabric_entity_links l set key = ?, mark = md5(?), told = '{}', valid_to = coalesce(l.valid_to, greatest(l.valid_from, ?::timestamptz)), why = null from theirs t where t.id = l.id
            SQL, [$company, $these, '{'.implode(',', $things).'}', $instead, $instead, now()->utc()->format('Y-m-d H:i:s.uP')]);

        // Nobody else is said to have been found by their number in Odoo either.
        DB::update(<<<'SQL'
            update fabric_entity_links l set told = (select coalesce(jsonb_object_agg(t.key, t.value), '{}') from jsonb_each(l.told) t where t.key not like 'odoo:%')
            where l.legal_entity_id = ? and l.kind = 'customer' and l.fabric_entity_id = any(?::bigint[]) and l.told::text like '%"odoo:%'
            SQL, [$company, '{'.implode(',', $things).'}']);

        // Where another one was refused against them, only that somebody was is left.
        foreach ($digests as $digest) {
            $met += DB::update(<<<'SQL'
                update fabric_entity_links l set told = (select coalesce(jsonb_object_agg(t.key, t.value), '{}') from jsonb_each(l.told) t where split_part(t.key, '|', 2) <> ?)
                where l.legal_entity_id = ? and l.kind = 'customer' and l.told::text like ?
                SQL, [$digest, $company, '%'.$digest.'%']);
        }

        return $met;
    }
}
