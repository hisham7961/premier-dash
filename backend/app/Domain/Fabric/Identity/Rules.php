<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use Illuminate\Support\Facades\DB;

/**
 * What two keys have to have in common before a rule says anything of them, and how sure that makes it.
 *
 * Only what one side names of the other, or a code that stands once on both sides, is certain. A name, a size and a price
 * are only ever a question to a person, asked with what speaks against it as well. The number of an order in two stores is
 * no rule at all: every store begins to count at the same number.
 */
final class Rules
{
    public const TABLE = 'things_alike';

    /** The version of each. A new one asks nobody again about what they decided. */
    public const VERSIONS = [
        'first_told' => 1, 'by_hand' => 1,
        'own_article' => 1, 'own_sku' => 1, 'same_gtin' => 1, 'same_sku' => 1, 'like_name' => 1,
        'same_person' => 1, 'same_record' => 1,
        'named_order' => 1, 'marketplace_number' => 1,
        'named_campaign' => 1, 'campaign_words' => 1, 'same_campaign_name' => 1,
        'same_project_name' => 1, 'same_tax_number' => 1, 'same_name' => 1, 'same_place_code' => 1,
    ];

    /** Something that stands more often than this on one side is a filler and says nothing. */
    private const TOO_OFTEN = 5;

    private const NAMES_AT_ONCE = 3000;

    private const DAYS_APART = 7;

    /** Two sides of which neither is the other: another origin, and what `b` is called already is not what `a` hangs on. */
    private const TWO = 'a.origin <> b.origin and (a.entity_id is null or b.entity_id is null or a.entity_id <> b.entity_id) and (a.is_new or b.is_new) and not a.waits and not b.waits';

    /** Writes what is alike into {@see self::TABLE}, the surest reason for each pair. */
    public function compare(int $company, string $kind): void
    {
        DB::statement('drop table if exists pg_temp.'.self::TABLE);
        DB::statement(<<<'SQL'
            create temporary table things_alike (
                id bigserial primary key, a_id bigint not null, b_id bigint not null, way varchar(8) not null, rule varchar(40) not null, sureness varchar(8) not null, evidence jsonb not null, against jsonb not null default '[]'
            ) on commit drop
            SQL);

        match ($kind) {
            'product' => $this->products(),
            'customer' => $this->customers(),
            'order' => $this->orders(),
            'campaign' => $this->campaigns(),
            'project' => $this->alike('a.plain = b.plain', 'same_project_name', 'rule', 'same_name'),
            'supplier' => $this->suppliers(),
            'place' => $this->places(),
        };

        // The database knows nothing of a table just made: it believes `things_alike` holds a few hundred rows where a
        // weak rule over things that look alike may have put millions, and `askNobodyTwice` below, and the questions of
        // `Matcher::ask`, each join it four times. Both are planned for the wrong size without this.
        DB::statement('analyze things_alike');
        $this->askNobodyTwice($company, $kind);
    }

    private function products(): void
    {
        // A line that says the number of an article means the one offer of it, or the one of its offers that carries the code.
        $this->put(<<<'SQL'
            select a.id, b.id, 'number', 'own_article', 'certain', jsonb_build_array(jsonb_build_object('code', 'names_the_number', 'ours', a.article, 'theirs', b.article)), '[]'::jsonb
            from things_told a join lateral (
                select o.*, count(*) over () as all_of_it, count(*) filter (where o.says_it) over () as that_say_it from (
                    select t.id, t.article, t.entity_id, coalesce(t.code = a.code, false) or (a.code is null and coalesce(t.other_code = a.other_code, false)) as says_it
                    from things_told t where t.origin = a.origin and t.article = a.article and not t.is_loose
                ) o
            ) b on b.all_of_it = 1 or (b.says_it and b.that_say_it = 1)
            where a.is_loose and a.article is not null and (a.entity_id is null or b.entity_id is null or a.entity_id <> b.entity_id)
            SQL);
        // The SKU on a line stands for the one article of the same source that carries it.
        $this->put(<<<'SQL'
            select a.id, b.id, 'code', 'own_sku', 'certain', jsonb_build_array(jsonb_build_object('code', 'same_sku', 'ours', a.code, 'theirs', b.code)), '[]'::jsonb
            from things_told a join things_told b on b.origin = a.origin and b.code = a.code and not b.is_loose and b.code_once
            where a.is_loose and a.article is null and (a.entity_id is null or b.entity_id is null or a.entity_id <> b.entity_id)
            SQL);

        $two = self::TWO;
        $often = self::TOO_OFTEN;
        // Once an article of its source carries another code now, what only names the old one says nothing of it.
        $isPast = static fn (string $one, string $code): string => "({$one}.is_loose and {$one}.entity_id is not null and exists (select 1 from things_told o where o.entity_id = {$one}.entity_id and o.origin = {$one}.origin and not o.is_loose and o.{$code} <> {$one}.{$code}))";
        $against = <<<'SQL'
            (case when not a.%1$s or not b.%1$s then jsonb_build_array(jsonb_build_object('code', 'stands_more_than_once')) else '[]' end)
                || (case when a.other_code <> b.other_code then jsonb_build_array(jsonb_build_object('code', 'bar_code_differs', 'ours', a.other_code, 'theirs', b.other_code)) else '[]' end)
            SQL;

        foreach (['same_gtin' => ['other_code', 'other_once', "a.other_code !~ '^(0[24]|00[24]|000000[02])'"], 'same_sku' => ['code', 'code_once', "length(a.code) >= 3 and a.code !~ '^0+$'"]] as $rule => [$code, $once, $says]) {
            $speaks = sprintf($against, $once);
            $evidence = $rule === 'same_gtin' ? 'same_bar_code' : 'same_sku';
            $doubt = $rule === 'same_gtin' ? "|| (case when {$says} then '[]' else jsonb_build_array(jsonb_build_object('code', 'made_in_house')) end)" : "|| (case when {$says} then '[]' else jsonb_build_array(jsonb_build_object('code', 'too_short')) end)";
            $this->put(<<<SQL
                with often as (select origin, {$code} from things_told where {$code} is not null group by 1, 2 having count(*) > {$often})
                select a, b, 'code', '{$rule}', case when against = '[]'::jsonb then 'certain' else 'likely' end, evidence, against from (
                    select a.id as a, b.id as b, jsonb_build_array(jsonb_build_object('code', '{$evidence}', 'ours', a.{$code}, 'theirs', b.{$code})) as evidence, {$speaks} {$doubt} as against
                    from things_told a join things_told b on b.{$code} = a.{$code} and a.id < b.id
                    where {$two} and not exists (select 1 from often o where o.{$code} = a.{$code}) and not {$isPast('a', $code)} and not {$isPast('b', $code)}
                ) alike
                SQL);
        }

        // What nothing certain was found for is compared by its name, some of them each time.
        DB::statement('set local pg_trgm.similarity_threshold = 0.55');
        DB::statement('create index on things_told using gin (plain gin_trgm_ops)');
        $sizes = "nullif(btrim(regexp_replace(%s.plain, '[^0-9]+', ' ', 'g')), '')";
        [$ours, $theirs] = [sprintf($sizes, 'a'), sprintf($sizes, 'b')];
        $this->put(<<<SQL
            with alone as materialized (
                select a.* from things_told a where a.source_id is not null and not a.is_loose and a.plain is not null
                    and not exists (select 1 from things_alike s where s.sureness = 'certain' and a.id in (s.a_id, s.b_id))
                    and not exists (select 1 from things_told o where o.entity_id = a.entity_id and o.origin <> a.origin)
                order by random() limit {$this->names()}
            )
            select a, b, 'rule', 'like_name', case when likeness >= 0.8 and against = '[]'::jsonb then 'likely' else 'weak' end,
                jsonb_build_array(jsonb_build_object('code', 'like_name', 'ours', ours, 'theirs', theirs, 'percent', (likeness * 100)::int)), against
            from (
                select a.id as a, b.id as b, a.name as ours, b.name as theirs, b.likeness,
                    (case when {$ours} is distinct from {$theirs} then jsonb_build_array(jsonb_build_object('code', 'size_differs')) else '[]' end)
                    || (case when a.currency = b.currency and least(a.price, b.price) > 0 and greatest(a.price, b.price) > 1.5 * least(a.price, b.price) then jsonb_build_array(jsonb_build_object('code', 'price_differs', 'ours', trim_scale(a.price)::text || ' ' || a.currency, 'theirs', trim_scale(b.price)::text || ' ' || b.currency)) else '[]' end)
                    || (case when a.other_code <> b.other_code then jsonb_build_array(jsonb_build_object('code', 'bar_code_differs', 'ours', a.other_code, 'theirs', b.other_code)) else '[]' end)
                    || (case when a.code <> b.code then jsonb_build_array(jsonb_build_object('code', 'sku_differs', 'ours', a.code, 'theirs', b.code)) else '[]' end) as against
                from alone a cross join lateral (
                    select t.*, similarity(t.plain, a.plain) as likeness from things_told t where t.plain % a.plain and t.origin <> a.origin and not t.is_loose order by similarity(t.plain, a.plain) desc, t.id limit 2
                ) b
                where {$two}
            ) alike
            SQL);
    }

    private function customers(): void
    {
        foreach (['code' => 'same_address', 'other_code' => 'same_telephone'] as $code => $evidence) {
            $once = $code === 'code' ? 'code_once' : 'other_once';
            $two = self::TWO;
            $often = self::TOO_OFTEN;
            $this->put(<<<SQL
                with often as (select origin, {$code} from things_told where {$code} is not null group by 1, 2 having count(*) > {$often})
                select a.id, b.id, 'person', 'same_person', case when a.{$once} and b.{$once} then 'certain' else 'weak' end, jsonb_build_array(jsonb_build_object('code', '{$evidence}')),
                    case when a.{$once} and b.{$once} then '[]'::jsonb else jsonb_build_array(jsonb_build_object('code', 'shared_by_several')) end
                from things_told a join things_told b on b.{$code} = a.{$code} and a.id < b.id
                where {$two} and not exists (select 1 from often o where o.{$code} = a.{$code})
                SQL);
        }

        // One record of the mirror carries an address and a telephone number that two customers of ours were known by.
        // The rules above would make them one through it; which of the two it is, is a question.
        DB::affectingStatement(<<<'SQL'
            update things_alike s set sureness = 'likely', rule = 'same_record', evidence = s.evidence || '[{"code": "same_record"}]' from things_told m
            where m.source_id is null and m.id in (s.a_id, s.b_id) and s.evidence @> '[{"code": "same_telephone"}]' and s.sureness = 'certain'
                and exists (select 1 from things_told e where e.code = m.code and e.id <> m.id)
            SQL);
    }

    private function orders(): void
    {
        $two = self::TWO;
        $days = self::DAYS_APART;
        $against = <<<SQL
            (case when a.currency <> b.currency then jsonb_build_array(jsonb_build_object('code', 'currency_differs', 'ours', a.currency, 'theirs', b.currency)) else '[]' end)
                || (case when a.currency = b.currency and a.amount <> b.amount then jsonb_build_array(jsonb_build_object('code', 'amount_differs', 'ours', trim_scale(a.amount)::text || ' ' || a.currency, 'theirs', trim_scale(b.amount)::text || ' ' || b.currency)) else '[]' end)
                || (case when abs(a.day - b.day) > {$days} then jsonb_build_array(jsonb_build_object('code', 'day_differs', 'ours', a.day, 'theirs', b.day)) else '[]' end)
            SQL;
        $this->put(<<<SQL
            select a, b, 'number', 'named_order', case when against = '[]'::jsonb then 'certain' else 'likely' end, evidence, against from (
                select a.id as a, b.id as b, jsonb_build_array(jsonb_build_object('code', 'names_the_number', 'ours', a.name, 'theirs', b.name)) as evidence,
                    (case when not b.code_once or (select count(*) from things_told s where s.source_id is not null and s.code = a.code) > 1 then jsonb_build_array(jsonb_build_object('code', 'stands_more_than_once')) else '[]' end) || {$against} as against
                from things_told a join things_told b on b.code = a.code and b.source_id is null where a.source_id is not null and {$two}
            ) alike
            SQL);
        // How often a number is named is counted over all of them, linked already or not.
        $this->put(<<<SQL
            with goes_by as materialized (
                select id, code as said from things_told where source_id is not null and code is not null union select id, lower(key) from things_told where source_id is not null
            ), named as (
                select a.id as a_id, b.id as b_id, count(*) over (partition by a.id) as of_a, count(*) over (partition by b.id) as of_b
                from things_told a join goes_by g on g.said = a.other_code join things_told b on b.id = g.id where a.source_id is not null and a.origin <> b.origin
            )
            select a, b, 'number', 'marketplace_number', case when against = '[]'::jsonb then 'certain' else 'likely' end, evidence, against from (
                select a.id as a, b.id as b, jsonb_build_array(jsonb_build_object('code', 'names_the_number', 'ours', a.name, 'theirs', b.name)) as evidence,
                    (case when n.of_a > 1 or n.of_b > 1 then jsonb_build_array(jsonb_build_object('code', 'stands_more_than_once')) else '[]' end) || {$against} as against
                from named n join things_told a on a.id = n.a_id join things_told b on b.id = n.b_id where {$two}
            ) alike
            SQL);
    }

    private function campaigns(): void
    {
        $two = self::TWO;
        $this->put(<<<SQL
            select a, b, 'number', 'named_campaign', case when often = 1 then 'certain' else 'likely' end, evidence, case when often = 1 then '[]'::jsonb else jsonb_build_array(jsonb_build_object('code', 'stands_more_than_once')) end from (
                select a.id as a, b.id as b, jsonb_build_array(jsonb_build_object('code', 'names_the_number', 'ours', a.name, 'theirs', b.name)) as evidence, (select count(*) from things_told s where s.code = a.code and s.key like 'c:%' and s.origin <> a.origin) as often
                from things_told a join things_told b on b.code = a.code and b.key like 'c:%' where a.key like 'u:%' and {$two}
            ) alike
            SQL);
        $this->put(<<<SQL
            select a, b, 'rule', 'campaign_words', case when often = 1 then 'likely' else 'weak' end, evidence, case when often = 1 then '[]'::jsonb else jsonb_build_array(jsonb_build_object('code', 'stands_more_than_once')) end from (
                select a.id as a, b.id as b, jsonb_build_array(jsonb_build_object('code', 'same_name', 'ours', a.name, 'theirs', b.name)) as evidence, count(*) over (partition by a.id) as often
                from things_told a join things_told b on b.plain = a.plain and b.key like 'c:%' where a.key like 'u:%' and {$two}
            ) alike where often <= 5
            SQL);
        $this->put(<<<SQL
            select a.id, b.id, 'rule', 'same_campaign_name', 'weak', jsonb_build_array(jsonb_build_object('code', 'same_name', 'ours', a.name, 'theirs', b.name)), '[]'::jsonb
            from things_told a join things_told b on b.plain = a.plain and a.id < b.id where left(a.key, 2) = left(b.key, 2) and {$two}
            SQL);
    }

    private function suppliers(): void
    {
        $this->alike('a.code = b.code and length(a.code) >= 5', 'same_tax_number', 'number', 'same_tax_number', "case when a.plain is distinct from b.plain then jsonb_build_array(jsonb_build_object('code', 'name_differs', 'ours', a.name, 'theirs', b.name)) else '[]' end");
        $this->alike('a.plain = b.plain', 'same_name', 'rule', 'same_name', "case when a.code <> b.code then jsonb_build_array(jsonb_build_object('code', 'tax_number_differs')) else '[]' end");
    }

    private function places(): void
    {
        $this->alike('a.plain = b.plain', 'same_name', 'rule', 'same_name');
        $this->alike('a.code = b.code and length(a.code) >= 2', 'same_place_code', 'number', 'same_code');
    }

    /** Two that say the same of themselves, which is a question and never an answer. */
    private function alike(string $on, string $rule, string $way, string $evidence, string $against = "'[]'"): void
    {
        $two = self::TWO;
        $this->put(<<<SQL
            select a.id, b.id, '{$way}', '{$rule}', case when ({$against})::jsonb = '[]'::jsonb then 'likely' else 'weak' end, jsonb_build_array(jsonb_build_object('code', '{$evidence}', 'ours', a.name, 'theirs', b.name)), ({$against})::jsonb
            from things_told a join things_told b on {$on} and a.id < b.id where {$two}
            SQL);
    }

    /**
     * What somebody said no to is left alone for as long as both sides say of themselves what they said then. If one of
     * them says something else, it may be asked again, and it is never answered by a rule.
     */
    private function askNobodyTwice(int $company, string $kind): void
    {
        DB::affectingStatement(<<<'SQL'
            with said_no as (
                select s.id, bool_or(r.told->>(o.origin || '|' || o.key) = o.mark and r.mark = k.mark) as as_then
                from things_alike s
                cross join lateral (values (s.a_id, s.b_id), (s.b_id, s.a_id)) turn (one, other)
                join things_told k on k.id = turn.one join things_told o on o.id = turn.other
                join fabric_entity_links r on r.legal_entity_id = ? and r.kind = ? and r.state = 'rejected' and r.valid_to is null and r.origin = k.origin and r.key = k.key and jsonb_exists(r.told, o.origin || '|' || o.key)
                group by s.id
            ), gone as (delete from things_alike s using said_no n where n.id = s.id and n.as_then)
            update things_alike s set sureness = 'likely', against = s.against || '[{"code": "refused_before"}]' from said_no n where n.id = s.id and not n.as_then
            SQL, [$company, $kind]);
    }

    private function put(string $select): void
    {
        DB::affectingStatement('insert into things_alike (a_id, b_id, way, rule, sureness, evidence, against) '.$select);
    }

    private function names(): int
    {
        return self::NAMES_AT_ONCE;
    }
}
