<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Fabric\Intake\Persons;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Everything the sources and the mirror tell of things of one kind in one company, put beside each other for as long as
 * the rules look at it: which key, what it is called, which codes it carries, and which thing it hangs on.
 *
 * Nothing here outlives the transaction. `code` and `other_code` are what a rule may compare: a SKU and a bar code, an
 * address and a telephone number as digests, the number of an order and the one it names elsewhere. A `loose` key is one
 * another row of the same source may stand for, as the SKU on a line for the article on offer. One that `waits` says
 * something else of itself than when it was linked, and only a look at everything knows what that means.
 */
final readonly class Told
{
    public const TABLE = 'things_told';

    private const PARTNERS_AT_ONCE = 2000;

    /** A name without its signs. */
    private const PLAIN = "nullif(btrim(regexp_replace(lower(%s), '[[:space:][:punct:]]+', ' ', 'g')), '')";

    public function __construct(private Persons $persons) {}

    /** @param  ?CarbonImmutable  $since  only what came in after it, with whatever carries the same codes; for orders and customers */
    public function gather(int $company, string $kind, ?CarbonImmutable $since): void
    {
        DB::statement('drop table if exists pg_temp.'.self::TABLE);
        DB::statement(<<<'SQL'
            create temporary table things_told (
                id bigserial primary key, origin varchar(28) not null, source_id bigint, key varchar(200) not null, is_loose boolean not null default false,
                name varchar(500), plain text, code text, other_code text, article text, is_listed boolean not null default false, waits boolean not null default false, price numeric(20, 6), amount numeric(20, 6), currency char(3), day date, is_new boolean not null default true,
                code_once boolean, other_once boolean, mark char(32), entity_id bigint, link_id bigint, is_made boolean not null default false,
                way varchar(8), rule varchar(40), version smallint, sureness varchar(8), evidence jsonb, against jsonb, told jsonb not null default '{}'
            ) on commit drop
            SQL);

        $books = CompanyAuthority::companiesBehind($company);
        $connections = $books === [] ? [] : DB::table('companies')->whereIn('id', $books)->distinct()->orderBy('odoo_connection_id')->pluck('odoo_connection_id')->map(static fn (mixed $one): int => (int) $one)->all();
        $these = ['company' => $company, 'books' => '{'.implode(',', $books).'}', 'connections' => '{'.implode(',', $connections).'}', 'since' => $since?->utc()->format('Y-m-d H:i:s.uP')];

        match ($kind) {
            'product' => $this->products($these),
            'customer' => $this->customers($company, $these),
            'supplier' => $this->suppliers($these),
            'order' => $this->orders($these),
            'campaign' => $this->campaigns($these),
            'project' => $this->projects($these),
            'place' => $this->places($these),
        };

        DB::statement('create index on things_told (code)');
        DB::statement('create index on things_told (other_code)');
        DB::statement('create index on things_told (article)');
        DB::statement('create unique index on things_told (origin, key)');
        // What a key says of itself. A decision about it holds until this is another one.
        DB::statement(<<<'SQL'
            update things_told t set
                mark = md5(concat_ws('|', coalesce(t.code, '-'), coalesce(t.other_code, '-'), coalesce(t.plain, '-'))),
                code_once = c.of_code = 1, other_once = c.of_other = 1
            from (
                select id, count(*) filter (where not is_loose) over (partition by origin, code) + (is_loose::int) as of_code,
                    count(*) filter (where not is_loose) over (partition by origin, other_code) + (is_loose::int) as of_other from things_told
            ) c where c.id = t.id
            SQL);
        DB::statement(<<<'SQL'
            update things_told t set entity_id = l.fabric_entity_id, link_id = l.id from fabric_entity_links l
            where l.legal_entity_id = ? and l.kind = ? and l.origin = t.origin and l.key = t.key and l.state = 'linked' and l.valid_to is null
            SQL, [$company, $kind]);

        if ($since !== null) {
            DB::update('update things_told t set waits = true from fabric_entity_links l where l.legal_entity_id = ? and l.id = t.link_id and l.mark <> t.mark', [$company]);
        }

        DB::statement('create index on things_told (entity_id)');
        DB::statement('analyze things_told');
    }

    /** @param  array<string, mixed>  $these */
    private function products(array $these): void
    {
        $gtin = self::gtin('d.barcode');
        $listing = Keys::sql('product', 'listings', 'f');
        $line = Keys::sql('product', 'order_lines', 'f');
        $stock = Keys::sql('product', 'stock', 'f');
        $plain = sprintf(self::PLAIN, 'd.name');
        $bySku = implode(' union all ', array_map(static fn (string $dataset): string => 'select f.connect_source_id, '.Keys::sql('product', $dataset, 'f').", null, f.sku, null, null, null, null, 4, f.id from fabric_{$dataset} f where f.legal_entity_id = :company", ['return_lines', 'supply_lines', 'freight_lines', 'defects']));

        self::put(<<<SQL
            with said (source, key, article, sku, barcode, name, price, currency, turn, id) as (
                select f.connect_source_id, {$listing}, f.product_key, f.sku, f.barcode, f.name, f.price, f.currency, 1, f.id from fabric_listings f where f.legal_entity_id = :company and f.gone_at is null
                union all select f.connect_source_id, {$line}, f.product_key, f.sku, f.barcode, f.name, f.unit_price, null, 2, f.id from fabric_order_lines f where f.legal_entity_id = :company
                union all select f.connect_source_id, {$stock}, f.product_key, f.sku, f.barcode, null, null, null, 3, f.id from fabric_stock f where f.legal_entity_id = :company
                union all {$bySku}
            ), d as (
                -- What is on offer knows its article best, and the last that was said of it holds.
                select distinct on (source, key) source, key, first_value(nullif(btrim(article), '')) over articles as article, bool_or(turn = 1) over (partition by source, key) as is_listed,
                    first_value(sku) over whole as sku, first_value(barcode) over codes as barcode, first_value(name) over names as name, price, currency
                from said where key is not null
                window whole as (partition by source, key order by sku is null, turn, id desc), codes as (partition by source, key order by barcode is null, turn, id desc), names as (partition by source, key order by name is null, turn, id desc),
                    articles as (partition by source, key order by article is null, turn, id desc)
                order by source, key, turn, id desc
            )
            insert into things_told (origin, source_id, key, article, is_listed, is_loose, name, plain, code, other_code, price, currency)
            select 'source:' || d.source, d.source, d.key, d.article, d.is_listed, d.key ~ '^[sb]:', d.name, {$plain}, nullif(lower(btrim(d.sku)), ''), {$gtin}, d.price, d.currency from d
            SQL, $these);
        // Where the article is on offer, a line or a count that only says its number and a code stands for one of its offers.
        DB::statement(<<<'SQL'
            update things_told t set is_loose = true where t.key ~ '^[pw]:' and not t.is_listed and exists (select 1 from things_told a where a.origin = t.origin and a.article = t.article and a.is_listed)
            SQL);
        self::put(<<<SQL
            insert into things_told (origin, key, name, plain, code, other_code, price, currency)
            select 'odoo:' || d.odoo_connection_id, d.odoo_id::text, d.name, {$plain}, nullif(lower(btrim(d.default_code)), ''), {$gtin}, d.list_price, d.currency_code
            from products d where d.odoo_connection_id = any(:connections::bigint[]) and (d.company_id is null or d.company_id = any(:books::bigint[])) and d.removed_at is null
            SQL, $these);
    }

    /**
     * A person of a source is a digest. Whoever stands in the mirror is made one here, for as long as it is looked at,
     * and only the number they have in Odoo is ever written down.
     *
     * @param  array<string, mixed>  $these
     */
    private function customers(int $company, array $these): void
    {
        $said = implode(' union ', array_map(static fn (string $dataset): string => "select connect_source_id as source, customer as key from fabric_{$dataset} where legal_entity_id = :company and customer is not null and (:since::timestamptz is null or taken_at >= :since::timestamptz)", Keys::datasets('customer')));
        // One that came now may be somebody another shop told of long ago.
        self::put(<<<SQL
            with now_told as ({$said}), d as (
                select source, key, true as is_new from now_told where left(key, 1) <> 'x'
                union select l.connect_source_id, l.key, false from fabric_entity_links l
                where l.legal_entity_id = :company and l.kind = 'customer' and l.state = 'linked' and l.valid_to is null and l.connect_source_id is not null
                    and (:since::timestamptz is null or l.key in (select key from now_told)) and left(l.key, 1) <> 'x'
            )
            insert into things_told (origin, source_id, key, code, other_code, is_new)
            select 'source:' || source, source, key, case when left(key, 1) in ('e', 'a') then key end, case when left(key, 1) = 't' then key end, bool_or(is_new) from d group by source, key
            SQL, $these);

        DB::table('partners')->whereRaw('odoo_connection_id = any(?::bigint[]) and (company_id is null or company_id = any(?::bigint[]))', [$these['connections'], $these['books']])
            ->where('is_customer', true)->whereNull('removed_at')->whereRaw('(commercial_partner_odoo_id is null or commercial_partner_odoo_id = odoo_id)')
            ->where(static fn ($some) => $some->whereNotNull('email')->orWhereNotNull('phone')->orWhereNotNull('mobile'))
            ->select(['id', 'odoo_connection_id', 'odoo_id', 'email', 'phone', 'mobile'])->chunkById(self::PARTNERS_AT_ONCE, function ($partners) use ($company): void {
                $rows = $partners->map(function (object $one) use ($company): array {
                    $phone = $one->mobile ?? $one->phone;
                    $phone = $phone === null ? null : $this->persons->digest($company, 'phone', (string) $phone);

                    return ['origin' => 'odoo:'.$one->odoo_connection_id, 'key' => (string) $one->odoo_id, 'code' => $one->email === null ? null : $this->persons->digest($company, 'email', (string) $one->email), 'other_code' => $phone, 'is_new' => false];
                })->filter(static fn (array $one): bool => $one['code'] !== null || $one['other_code'] !== null)->values()->all();
                DB::table(self::TABLE)->insert($rows);
            });
    }

    /** @param  array<string, mixed>  $these */
    private function suppliers(array $these): void
    {
        $supply = Keys::sql('supplier', 'supplies', 'f');
        $defect = Keys::sql('supplier', 'defects', 'f');
        $plain = sprintf(self::PLAIN, '%s');
        self::put(sprintf(<<<SQL
            with said as (
                select f.connect_source_id as source, {$supply} as key, f.supplier_name as name, f.id from fabric_supplies f where f.legal_entity_id = :company
                union all select f.connect_source_id, {$defect}, null, 0 from fabric_defects f where f.legal_entity_id = :company
            ), d as (select distinct on (source, key) source, key, name from said where key is not null order by source, key, name is null, id desc)
            insert into things_told (origin, source_id, key, name, plain) select 'source:' || source, source, key, name, {$plain} from d
            SQL, 'name'), $these);
        // The branches and contacts of a supplier are that supplier: the mirror says so itself.
        self::put(sprintf(<<<SQL
            insert into things_told (origin, key, name, plain, code)
            select 'odoo:' || p.odoo_connection_id, p.odoo_id::text, p.name, {$plain}, nullif(upper(regexp_replace(p.vat, '[^[:alnum:]]+', '', 'g')), '') from partners p
            where p.odoo_connection_id = any(:connections::bigint[]) and (p.company_id is null or p.company_id = any(:books::bigint[])) and p.is_supplier and p.removed_at is null
                and (p.commercial_partner_odoo_id is null or p.commercial_partner_odoo_id = p.odoo_id)
            SQL, 'p.name'), $these);
    }

    /** @param  array<string, mixed>  $these */
    private function orders(array $these): void
    {
        $number = "nullif(lower(btrim(o.number, ' #')), '')";
        $named = "nullif(lower(btrim(o.refs->>'marketplace', ' #')), '')";
        self::put(<<<SQL
            with came as (
                select o.id, {$number} as number, {$named} as named, lower(o.key) as key from fabric_orders o where o.legal_entity_id = :company and :since::timestamptz is not null and o.taken_at >= :since::timestamptz
            ), of_them (said) as (select number from came union select named from came union select key from came)
            insert into things_told (origin, source_id, key, name, code, other_code, amount, currency, day, is_new)
            select 'source:' || o.connect_source_id, o.connect_source_id, o.key, coalesce(o.number, o.key), {$number}, {$named}, o.total, o.currency, o.on_day, :since::timestamptz is null or o.taken_at >= :since::timestamptz
            from fabric_orders o where o.legal_entity_id = :company and o.is_test is not true
                -- Whoever says the same is looked at as well, or a number that stands twice would seem to stand once.
                and (:since::timestamptz is null or o.id in (select id from came) or {$number} in (select said from of_them where said is not null)
                    or {$named} in (select said from of_them where said is not null) or lower(o.key) in (select said from of_them where said is not null))
            SQL, $these);
        self::put(<<<'SQL'
            insert into things_told (origin, key, name, code, amount, currency, day)
            select 'odoo:' || s.odoo_connection_id, s.odoo_id::text, s.name, nullif(lower(btrim(s.client_order_ref, ' #')), ''), s.amount_total, s.currency_code, s.date_order::date
            from sales_orders s where s.company_id = any(:books::bigint[]) and s.removed_at is null and s.client_order_ref is not null
                and lower(btrim(s.client_order_ref, ' #')) in (select code from things_told where is_new)
            SQL, $these);
    }

    /** @param  array<string, mixed>  $these */
    private function campaigns(array $these): void
    {
        $order = Keys::sql('campaign', 'orders', 'o');
        $visit = Keys::sql('campaign', 'web_days', 'w');
        $spent = Keys::sql('campaign', 'ad_days', 'a');
        $plain = sprintf(self::PLAIN, 'd.name');
        self::put(<<<SQL
            with d (source, key, name, code, currency, is_loose) as (
                select c.connect_source_id, 'c:' || c.key, c.name, lower(c.key), c.currency, false from fabric_campaigns c where c.legal_entity_id = :company and c.level = 'campaign'
                union all select distinct a.connect_source_id, {$spent}, null, lower(btrim(a.campaign_key)), null::bpchar, false from fabric_ad_days a
                where a.legal_entity_id = :company and {$spent} is not null and not exists (select 1 from fabric_campaigns c where c.connect_source_id = a.connect_source_id and c.level = 'campaign' and c.key = btrim(a.campaign_key))
                union all select source, key, min(name), min(lower(btrim(name))), null, false from (
                    select o.connect_source_id as source, {$order} as key, o.came_campaign as name from fabric_orders o where o.legal_entity_id = :company and {$order} is not null
                    union all select w.connect_source_id, {$visit}, w.campaign from fabric_web_days w where w.legal_entity_id = :company and {$visit} is not null
                ) came group by source, key
            )
            insert into things_told (origin, source_id, key, is_loose, name, plain, code, currency)
            select 'source:' || d.source, d.source, d.key, d.is_loose, coalesce(d.name, substr(d.key, 3)), {$plain}, d.code, d.currency from d
            SQL, $these);
    }

    /** @param  array<string, mixed>  $these */
    private function projects(array $these): void
    {
        $said = implode(' union ', array_map(static fn (string $dataset): string => 'select f.connect_source_id as source, '.Keys::sql('project', $dataset, 'f')." as key from fabric_{$dataset} f where f.legal_entity_id = :company", Keys::datasets('project')));
        $plain = sprintf(self::PLAIN, 'd.name');
        self::put(<<<SQL
            with d as (
                select said.source, said.key, substr(said.key, 3) as name from ({$said}) said where said.key <> :itself
                union all select s.id, :itself, s.name from connect_sources s where s.legal_entity_id = :company and s.state <> 'found' and s.kind in ('project', 'app')
            )
            insert into things_told (origin, source_id, key, name, plain) select 'source:' || d.source, d.source, d.key, d.name, {$plain} from d
            SQL, $these + ['itself' => Keys::ITSELF]);
    }

    /** @param  array<string, mixed>  $these */
    private function places(array $these): void
    {
        $place = Keys::sql('place', 'stock', 'f');
        $plain = sprintf(self::PLAIN, 'd.name');
        self::put(<<<SQL
            with d as (select distinct on (f.connect_source_id, {$place}) f.connect_source_id as source, {$place} as key, f.place_name as name from fabric_stock f
                where f.legal_entity_id = :company and {$place} is not null order by f.connect_source_id, {$place}, f.place_name is null, f.id desc)
            insert into things_told (origin, source_id, key, name, plain, code) select 'source:' || d.source, d.source, d.key, coalesce(d.name, d.key), {$plain}, lower(d.key) from d
            SQL, $these);
        self::put(<<<SQL
            insert into things_told (origin, key, name, plain, code) select 'odoo:' || d.odoo_connection_id, d.odoo_id::text, d.name, {$plain}, nullif(lower(btrim(d.code)), '')
            from warehouses d where d.company_id = any(:books::bigint[])
            SQL, $these);
    }

    /** @param  array<string, mixed>  $these  what may stand in the statement; what does not is left out */
    private static function put(string $sql, array $these): void
    {
        DB::affectingStatement(...self::numbered($sql, $these));
    }

    /**
     * A name may stand more than once in a statement, which the driver does not take.
     *
     * @param  array<string, mixed>  $these
     * @return array{string, list<mixed>}
     */
    public static function numbered(string $sql, array $these): array
    {
        $bound = [];
        $sql = (string) preg_replace_callback('/(?<![:\[]):([a-z]+)\b/', static function (array $name) use ($these, &$bound): string {
            $bound[] = $these[$name[1]];

            return '?';
        }, $sql);

        return [$sql, $bound];
    }

    /** A bar code with its check digit right, as fourteen digits, or nothing. */
    private static function gtin(string $said): string
    {
        $digits = "regexp_replace({$said}, '[[:space:]-]+', '', 'g')";

        return <<<SQL
            (case when {$digits} ~ '^([0-9]{8}|[0-9]{12,14})$' and {$digits} !~ '^0+$' then (
                select g.code from (select lpad({$digits}, 14, '0') as code) g
                where (10 - (select sum(substr(g.code, i, 1)::int * case when i % 2 = 1 then 3 else 1 end) from generate_series(1, 13) i) % 10) % 10 = substr(g.code, 14, 1)::int
            ) end)
            SQL;
    }
}
