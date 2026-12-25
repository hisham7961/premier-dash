<?php

declare(strict_types=1);

/**
 * Put the strategic center's records over a benchmark mirror, in the number a busy group has after a year.
 *
 * `tools/screens/demo/legal.php` writes an invented world the way people and the unattended work write one, the
 * center's part of it included. It is right in every detail and small. This takes what its first company has in
 * the center and writes it again:
 *
 *   - for `--companies` companies of the benchmark, the center turned on in each;
 *   - `--breadth` times over in each, for what a company has many of: competitors, markets, opportunities, papers,
 *     plans with their objectives and initiatives, decisions, partners, finds, tasks and approvals;
 *   - `--months` times, each a month further back, for what is written every day: briefs, watches, findings and
 *     incidents, forecasts, the runs and steps of the officer, scores, visits. Of the months gone by the incidents are settled;
 *   - and it gives each competitor `--items` things more it sells, each on a page of its own that was read `--looks`
 *     times in a year, its words, its observations, its prices and what changed of them.
 *
 * What is about somebody's record stays about it: a number is written so that it says which record of the world it
 * comes from and which copy it is of, and every column and every JSON value that names one is taken along.
 *
 *      9 C KKKKK RRRRRR      C: what is copied (1 once in a company, 2 in breadth, 3 by month, 4 both)
 *                            K: which copy, R: the number in the world
 *
 * What still points at a record that did not come is taken away at the end, and what the database allows once is
 * there once; both are counted. EVERY RECORD IS INVENTED. It writes only into a database whose name says `bench` or
 * `perf`, and needs an account that may set `session_replication_role`.
 *
 *   php tools/bench/strategy-records.php --database=premier_bench --world=pd_demo
 *   php tools/bench/strategy-records.php --database=premier_bench --world=pd_demo --companies=8 --breadth=4 --months=12 --items=12 --looks=26
 */
use App\Models\AppSetting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$options = [
    'database' => 'premier_bench', 'world' => 'pd_demo',
    'companies' => 2, 'breadth' => 2, 'months' => 2, 'items' => 2, 'looks' => 6,
    'username' => 'postgres', 'password' => '',
];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? max(1, (int) $matches[2]) : $matches[2];
}

$stop = static function (string $why): never {
    fwrite(STDERR, $why."\n");
    exit(1);
};

if (! preg_match('/bench|perf/i', $options['database']) || app()->isProduction()) {
    $stop("Refused: \"{$options['database']}\" is not the name of a benchmark database, and this writes invented records.");
}

$given = config('database.connections.pgsql');
config([
    'database.connections.world' => [...$given, 'database' => $options['world']],
    'database.connections.bench' => [...$given, 'database' => $options['database'], 'username' => $options['username'], 'password' => $options['password']],
]);
$world = DB::connection('world');
$bench = DB::connection('bench');
[$breadth, $months, $items, $looks] = [$options['breadth'], $options['months'], $options['items'], $options['looks']];

$release = 'select string_agg(migration, chr(10) order by migration) as said from migrations';

if ($world->selectOne($release)->said !== $bench->selectOne($release)->said) {
    $stop("{$options['world']} and {$options['database']} stand on different releases. Bring both to this one with php artisan premier:upgrade.");
}

if ($bench->selectOne('select exists (select 1 from strategy_companies) as held')->held) {
    $stop("{$options['database']} holds records of the center already.");
}

/** The company of the world that has one of everything. */
$from = (int) ($world->selectOne('select legal_entity_id as id from strategy_opportunities group by 1 order by count(*) desc, 1 limit 1')->id ?? 0);

if ($from === 0) {
    $stop("{$options['world']} holds nothing of the center. Make it with tools/screens/demo/legal.php.");
}

/** Those with trading behind them first, then the others that are no plan. */
$into = array_map(static fn (object $row): int => (int) $row->id, $bench->select("select e.id from legal_entities e
    where e.kind <> 'planned' and e.functional_currency is not null
    order by exists (select 1 from legal_entity_companies c where c.legal_entity_id = e.id) desc, e.id limit {$options['companies']}"));

// ── What is copied, and how often ────────────────────────────────────────────────────────────

const ONCE = 1;
const BROAD = 2;
const MONTHLY = 3;
const BOTH = 4;

/** Who a company is, what it is allowed and what watches over it is there once. */
const THERE_ONCE = '/^(strategy_(companies|profile_versions|profile_facts|brands|brand_roles|assets|score_models|score_proposals|guardians|guardian_versions|guardian_proposals|officer_mandates|brief_settings|saved_views|evidence_imports|channel_imports|feedback_sums|presence_places|capital_options|capital_ties|calibrations|watchlists|research_exclusions)|research_(budgets|pauses))$/';

/** What is written every day whatever else there is. */
const EACH_MONTH = '/^(strategy_(briefs|brief_marks|meetings|guard_runs|findings|incidents|incident_steps|remedies|forecasts|officer_runs|officer_steps|opportunity_looks|site_checks|social_posts|channel_figures|register_changes|research_runs|research_steps|searches)|research_usage)$/';

/** What is written every day about each thing there are many of. */
const OF_EACH_EACH_MONTH = '/^(strategy_(evidence|evidence_links|evidence_sightings|scores|rival_prices|rival_changes|rival_sightings|rival_outlooks|market_facts|opportunity_readings|opportunity_signs|plan_readings|watch_changes|finds|mentions)|research_visits)$/';

/** Belongs to nobody, or to a group: as the world has it, once. */
const LEFT = '/^(research_(adapters|lists|ceilings|ceiling_companies|translations)|strategy_(group_view|calibration).*)$/';

$copied = static fn (string $table): int => match (1) {
    preg_match(THERE_ONCE, $table) => ONCE, preg_match(EACH_MONTH, $table) => MONTHLY, preg_match(OF_EACH_EACH_MONTH, $table) => BOTH, default => BROAD,
};

$tables = array_values(array_filter(array_map(static fn (object $row): string => $row->t, $bench->select("select tablename as t from pg_tables where schemaname = 'public' and tablename ~ '^(strategy|research)_' order by 1")),
    static fn (string $table): bool => preg_match(LEFT, $table) !== 1));
$tables = [...$tables, 'tasks', 'approvals'];

$columns = $points = $only = [];

foreach ($bench->select("select table_name as t, column_name as c, is_nullable = 'YES' as may, data_type as type, character_maximum_length as room from information_schema.columns
    where table_schema = 'public' and is_generated = 'NEVER' order by table_name, ordinal_position") as $row) {
    $columns[$row->t][$row->c] = $row;
}

foreach ($bench->select("select c.conrelid::regclass::text as t, a.attname as c, c.confrelid::regclass::text as parent from pg_constraint c
    join unnest(c.conkey, c.confkey) as k(mine, theirs) on true
    join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.mine join pg_attribute b on b.attrelid = c.confrelid and b.attnum = k.theirs
    where c.contype = 'f' and b.attname = 'id'") as $row) {
    $points[$row->t][$row->c] = $row->parent;
}

/** Named by its number and not held by a key. */
$held = [
    'research_version_id' => 'research_page_versions', 'research_page_version_id' => 'research_page_versions', 'taken_version_id' => 'research_page_versions',
    'research_page_id' => 'research_pages', 'research_observation_id' => 'research_observations', 'watchlist_id' => 'strategy_watchlists', 'task_id' => 'tasks',
];

foreach ($tables as $table) {
    foreach (array_intersect_key($held, $columns[$table]) as $column => $parent) {
        $points[$table][$column] ??= $parent;
    }
}

/** Which record a JSON value or a word names. A page's version has the same word in the law, and there it has no address beside it. */
$named = [
    'evidenceIds' => 'strategy_evidence', 'evidence_ids' => 'strategy_evidence', 'finding_ids' => 'strategy_presence_findings', 'observation_id' => 'research_observations',
    'version_id' => 'research_page_versions', 'market_id' => 'strategy_markets', 'brand_id' => 'strategy_brands', 'option_id' => 'strategy_capital_options', 'import_id' => 'strategy_evidence_imports',
];
$worded = ['offer' => 'strategy_offers', 'brand' => 'strategy_brands', 'asset' => 'strategy_assets', 'opportunity' => 'strategy_opportunities', 'presence' => 'strategy_presence_places', 'party' => 'strategy_parties'];
$linked = ['competitors' => 'strategy_parties', 'opportunities' => 'strategy_opportunities', 'plans' => 'strategy_plans', 'decisions' => 'strategy_decisions', 'incidents' => 'strategy_incidents', 'markets' => 'strategy_markets'];

/** The number of a record in the first copy. */
$number = static fn (string $table, int|string $id): int => (int) sprintf('9%d00000%06d', $copied($table), (int) $id);

$inWords = static function (string $text) use ($number, $worded, $linked): string {
    $text = (string) preg_replace_callback('/\b('.implode('|', array_keys($worded)).'):(\d{1,6})\b/', static fn (array $m): string => $m[1].':'.$number($worded[$m[1]], $m[2]), $text);

    return (string) preg_replace_callback('#(/strategy/)('.implode('|', array_keys($linked)).')/(\d{1,6})\b#', static fn (array $m): string => $m[1].$m[2].'/'.$number($linked[$m[2]], $m[3]), $text);
};

$inside = static function (mixed $value, string $key = '') use (&$inside, $named, $number, $inWords): mixed {
    return match (true) {
        is_array($value) => (static function () use ($value, $key, &$inside): array {
            $told = [];

            foreach ($value as $under => $one) {
                $told[$under] = $inside($one, is_int($under) ? $key : $under);
            }

            return $told;
        })(),
        is_int($value) && isset($named[$key]) => $number($named[$key], $value),
        is_string($value) => $inWords($value),
        default => $value,
    };
};

// ── The world, beside the tables it goes into ────────────────────────────────────────────────

$started = microtime(true);
$bench->beginTransaction();
$bench->statement("set local session_replication_role = 'replica'");
$bench->statement("set local work_mem = '256MB'");
$bench->statement('create schema world');

/** A number of the world in the copy asked for: `$g` the company, `$k` which one, `$n` how many months ago. */
$bench->unprepared("create function world.in_copy(said text, g int, k int, n int) returns text language sql immutable parallel safe as \$\$
    select case when said !~ '9[1-4]00000' then said else regexp_replace(regexp_replace(regexp_replace(regexp_replace(said,
        '\\m9100000(\\d{6})\\M', '91' || lpad(g::text, 5, '0') || '\\1', 'g'),
        '\\m9200000(\\d{6})\\M', '92' || lpad((g * {$breadth} + k)::text, 5, '0') || '\\1', 'g'),
        '\\m9300000(\\d{6})\\M', '93' || lpad((g * {$months} + n)::text, 5, '0') || '\\1', 'g'),
        '\\m9400000(\\d{6})\\M', '94' || lpad(((g * {$breadth} + k) * {$months} + n)::text, 5, '0') || '\\1', 'g') end \$\$;
create function world.earlier(said text, n int) returns text language plpgsql immutable as \$\$
    declare day text; begin
        if n = 0 or said is null then return said; end if;
        for day in select distinct m[1] from regexp_matches(said, '\\m(20\\d\\d-[01]\\d-[0-3]\\d)', 'g') m order by 1 loop
            said := replace(said, day, to_char(day::date - n * 30, 'YYYY-MM-DD'));
        end loop;
        return said; end \$\$;
create function world.at_another(said text, copy int) returns text language sql immutable parallel safe as \$\$
    select case when copy = 0 then said else regexp_replace(said, '(https?://)([a-z0-9.-]+\\.[a-z])', '\\1c' || copy || '.\\2', 'g') end \$\$;
create function world.digest(said text) returns text language sql immutable parallel safe as \$\$ select encode(sha256(convert_to(said, 'UTF8')), 'hex') \$\$;");
$bench->statement('create table world.goes_into (g integer primary key, id bigint, book bigint, currency char(3))');

foreach ($into as $g => $id) {
    $bench->insert('insert into world.goes_into select ?, e.id, (select min(company_id) from legal_entity_companies c where c.legal_entity_id = e.id), e.functional_currency from legal_entities e where e.id = ?', [$g, $id]);
}

$filled = [];

foreach ($tables as $table) {
    $where = match (true) {
        in_array($table, ['tasks', 'approvals'], true) => "legal_entity_id = {$from} and ".($table === 'tasks' ? "kind like 'strategy.%'" : "operation ~ '^(strategy|research)[.]'"),
        isset($columns[$table]['legal_entity_id']) => "legal_entity_id = {$from}",
        default => 'true',
    };
    $rows = [];

    foreach ($world->select("select to_jsonb(t) as said from {$table} t where {$where}") as $row) {
        $row = json_decode($row->said, true, flags: JSON_THROW_ON_ERROR);

        foreach ($row as $column => $value) {
            $type = $columns[$table][$column]->type ?? '';
            $parent = $points[$table][$column] ?? null;
            $row[$column] = match (true) {
                $value === null || $value === 0 => $value,
                $column === 'id' => $number($table, $value),
                in_array($column, ['record_id', 'subject_id'], true) => (static function () use ($row, $column, $value, $number, $tables): ?int {
                    $of = (string) ($row[str_replace('_id', '_type', $column)] ?? (($row['kind'] ?? '') === 'board.decision' ? 'strategy_decisions' : ''));
                    $of = str_contains($of, '\\') ? Str::snake(Str::pluralStudly(class_basename($of))) : $of;

                    return in_array($of, $tables, true) ? $number($of, $value) : null;
                })(),
                $parent !== null && in_array($parent, $tables, true) => $number($parent, $value),
                $type === 'jsonb' => $inside($value),
                is_string($value) => $inWords($value),
                default => $value,
            };
        }

        // What is about a record that is not taken along has nothing to be about here.
        if (! array_filter($row, static fn (mixed $value, string $column): bool => $value === null && isset($columns[$table][$column]) && ! $columns[$table][$column]->may, ARRAY_FILTER_USE_BOTH)) {
            $rows[] = $row;
        }
    }

    if ($rows !== []) {
        $bench->statement("create table world.{$table} (like public.{$table})");

        foreach (array_chunk($rows, 200) as $some) {
            $bench->insert("insert into world.{$table} select * from json_populate_recordset(null::public.{$table}, ?::json)", [json_encode($some, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)]);
        }

        $filled[] = $table;
    }
}

// ── Written, copy by copy ────────────────────────────────────────────────────────────────────

/** A digest by which a record is told from another. */
$digests = static fn (string $column, ?int $room): bool => ($room === 64 || $room === 40) && preg_match('/digest|sha256|^key$|fingerprint|identity|slot|aim|origin/', $column) === 1;
$written = [];

foreach ($filled as $table) {
    $kind = $copied($table);
    $copy = match ($kind) {
        ONCE => 'g.g', BROAD => "(g.g * {$breadth} + k)", MONTHLY => 'g.g', BOTH => "(g.g * {$breadth} + k)"
    };
    $which = match ($kind) {
        ONCE => 'g.g', BROAD => "(g.g * {$breadth} + k)", MONTHLY => "(g.g * {$months} + n)", BOTH => "((g.g * {$breadth} + k) * {$months} + n)"
    };
    $inTime = in_array($kind, [MONTHLY, BOTH], true);
    // What somebody published in another month stands at another address.
    $copy = in_array($table, ['strategy_social_posts', 'strategy_mentions'], true) ? $which : $copy;
    $chosen = [];

    foreach ($columns[$table] as $column => $about) {
        $parent = $points[$table][$column] ?? null;
        $was = "w.\"{$column}\"";
        $isDay = in_array($about->type, ['date', 'timestamp with time zone', 'timestamp without time zone'], true);
        $chosen[$column] = match (true) {
            $column === 'legal_entity_id' => 'g.id',
            in_array($parent, ['companies'], true) => "case when {$was} is null then null else g.book end",
            $parent === 'users' => "case when {$was} is null then null when exists (select 1 from public.users u where u.id = {$was}) then {$was} else 1 end",
            $parent === 'jurisdictions' => $was,
            $parent === 'product_brands' => "case when {$was} is null then null else (select b.id from public.product_brands b order by b.id offset ({$was} + g.g * 7) % (select greatest(count(*), 1) from public.product_brands) limit 1) end",
            // A file or a conversation of the world stayed there; where a record cannot be without one, any of this database stands for it.
            $parent !== null && ! in_array($parent, $tables, true) => $about->may ? 'null' : "(select min(o.id) from public.{$parent} o)",
            $about->type === 'bigint' => "world.in_copy({$was}::text, g.g, k, n)::bigint",
            $isDay => $inTime ? "{$was} - n * interval '30 days'" : $was,
            $about->type === 'jsonb' && $inTime && $kind === MONTHLY => "world.earlier(world.at_another(world.in_copy({$was}::text, g.g, k, n), {$copy}), n)::jsonb",
            $about->type === 'jsonb' => "world.at_another(world.in_copy({$was}::text, g.g, k, n), {$copy})::jsonb",
            $column === 'address_digest' && isset($columns[$table]['address']) => "world.digest(world.at_another(w.address, {$copy}))",
            $digests($column, $about->room) => "case when {$which} = 0 then {$was} else world.digest({$was} || '~' || {$which}) end",
            $column === 'host' && $table === 'research_hosts' => "case when {$copy} = 0 then {$was} else 'c' || {$copy} || '.' || {$was} end",
            in_array($column, ['slot', 'round', 'run_key'], true) && $about->room !== null => "world.earlier({$was}, n)",
            in_array($column, ['name', 'folded', 'title'], true) && $kind === BROAD && ! str_starts_with($table, 'research_') => "left({$was}, ".(($about->room ?? 200) - 4).") || case when k = 0 then '' else ' ' || (k + 1) end",
            in_array($column, ['key', 'identity', 'origin_key', 'request_key', 'compared'], true) && $kind !== ONCE => "world.in_copy({$was}, g.g, k, n) || case when {$which} % ({$breadth} * {$months}) = 0 then '' else '~' || {$which} end",
            in_array($about->type, ['character varying', 'text'], true) => "world.at_another(world.in_copy({$was}, g.g, k, n), {$copy})",
            default => $was,
        };
    }

    foreach ($chosen as $column => $said) {
        $room = $columns[$table][$column]->room;
        $chosen[$column] = $room === null || $said === "w.\"{$column}\"" ? $said : "left({$said}, {$room})";
    }

    // The months gone by are behind the company: what was found then is settled.
    if ($table === 'strategy_incidents') {
        $chosen['state'] = "case when n > 0 then 'settled' else w.state end";
        $chosen['closed_why'] = "case when n > 0 then 'not_found_any_more' else w.closed_why end";
        $chosen['closed_at'] = "case when n > 0 then w.last_seen_at - n * interval '30 days' + interval '9 days' else w.closed_at end";
        $chosen['quiet_until'] = 'case when n > 0 then null else w.quiet_until end';
    }

    if ($table === 'strategy_remedies') {
        $chosen['state'] = "case when n > 0 then 'dropped' else w.state end";
    }

    // Nobody closes four times the work of a year behind a company, and a new thing is not as old as the first.
    $names = '"'.implode('", "', array_keys($chosen)).'"';
    $n = $inTime ? $months : 1;
    $k = in_array($kind, [BROAD, BOTH], true) ? $breadth : 1;
    $of = "world.{$table} w cross join world.goes_into g cross join generate_series(0, {$k} - 1) as k(k) cross join generate_series(0, {$n} - 1) as n(n)";
    $wrote = $bench->affectingStatement("insert into public.{$table} ({$names}) select ".implode(', ', $chosen)." from {$of} order by n desc, g.g, k, w.id on conflict do nothing");
    $written[$table] = ['wrote' => $wrote, 'met' => (int) $bench->selectOne("select count(*) as held from {$of}")->held - $wrote];
}

// ── What each competitor sells, read again and again over a year ─────────────────────────────

/** The number of one of these: after everything above, and in one piece for each table. */
$made = 8_000_000_000_000;
$day = 'current_date - ((l.l * 365) / '.$looks.')::int';
$bench->statement("create table world.sold as
    select row_number() over (order by p.id, i) as id, p.id as party, p.legal_entity_id as entity, i, g.currency,
        'https://shop' || p.id || '.example/p/' || i as address, 2 + (p.id % 23) + i as costs
    from public.strategy_parties p join public.strategy_rivals r on r.strategy_party_id = p.id join world.goes_into g on g.id = p.legal_entity_id cross join generate_series(1, {$items}) i");
$bench->statement("create table world.seen as
    select row_number() over (order by s.id, l.l desc) as id, s.id as sold, s.party, s.entity, s.address, s.currency, l.l as l, {$looks} - l.l as number,
        (case when l.l = 0 then date_trunc('second', now()) - interval '3 hours' else ({$day})::timestamp at time zone 'UTC' + interval '6 hours' end) as at, ({$day})::date as on_day,
        -- One look in three finds another price; what it was before is what the look before found.
        round((s.costs * (1 + 0.04 * (((l.l / 3) * 7 + s.id) % 9 - 4)))::numeric, 3) as amount
    from world.sold s cross join generate_series(0, {$looks} - 1) l(l)");
$bench->statement('create unique index on world.seen (id)');
$bench->statement('create index on world.seen (sold, l)');
$bench->statement('analyze world.seen');

$put = static function (string $table, string $columns, string $select) use ($bench, &$written): void {
    $written[$table] ??= ['wrote' => 0, 'met' => 0];
    $written[$table]['wrote'] += $bench->affectingStatement("insert into public.{$table} ({$columns}) {$select}");
};

$put('research_hosts', 'id, host, standing, created_at, updated_at', "select distinct {$made} + party, 'shop' || party || '.example', 'open', now() - interval '1 year', now() from world.sold");
$put('research_pages', 'id, research_host_id, address_digest, address, title, language, market, state, access, visited_at, read_at, changed_at, created_at, updated_at',
    "select {$made} + s.id, {$made} + s.party, world.digest(s.address), s.address, 'Invented article ' || s.i, 'en', null, 'read', 'plain', x.at, x.at, x.at, now() - interval '1 year', now()
     from world.sold s join world.seen x on x.sold = s.id and x.l = 0");
$put('research_page_versions', 'id, research_page_id, number, because, kind, access, title, language, wording, wording_until, wording_digest, facts_digest, links, signs, bytes, extraction, observed_at',
    "select {$made} + x.id, {$made} + x.sold, x.number, case when x.number = 1 then 'first' else 'changed' end, 'html', 'plain', 'Invented article', 'en',
        case when x.l * 365 / {$looks} < 180 then repeat('An invented description of an article that nobody sells, in the length a page of a shop has. ', 12) || x.amount end,
        x.on_day + 180, world.digest('w' || x.id), world.digest('f' || x.id), '[]', '[]', 48000 + x.id % 9000, (select max(extraction) from world.research_page_versions), x.at from world.seen x");
$put('research_observations', 'id, research_page_version_id, item, about, named, attribute, said, number, currency, place, nature, method, excerpt, doubts, digest, observed_at',
    "select {$made} + x.id * 3 + a.a, {$made} + x.id, 1, 'product', 'Invented article', case a.a when 0 then 'price' when 1 then 'availability' else 'rating' end, case a.a when 1 then 'https://schema.org/InStock' end,
        case a.a when 0 then x.amount when 2 then 4.2 end, case a.a when 0 then x.currency end, null, case a.a when 2 then 'opinion' else 'statement' end, 'json_ld', left('Invented article ' || x.amount, 80), '[]', world.digest('o' || x.id || a.a), x.at
     from world.seen x cross join generate_series(0, 2) a(a)");
$put('research_visits', 'id, research_host_id, research_page_id, what, state, status, hops, bytes, milliseconds, at',
    "select {$made} + x.id, {$made} + x.party, {$made} + x.sold, 'page', 'read', 200, 0, 48000 + x.id % 9000, 180 + x.id % 700, x.at from world.seen x");
$put('strategy_rival_pages', 'id, legal_entity_id, strategy_party_id, address, address_digest, kind, found_by, is_followed, research_page_id, taken_version_id, state, tried_at, read_at, needs, created_at, updated_at',
    "select {$made} + s.id, s.entity, s.party, s.address, world.digest(s.address), 'product', 'site', true, {$made} + s.id, {$made} + x.id, 'read', x.at, x.at, '[]', now() - interval '1 year', now()
     from world.sold s join world.seen x on x.sold = s.id and x.l = 0");
$put('strategy_rival_items', 'id, legal_entity_id, strategy_party_id, strategy_rival_page_id, kind, name, folded, brand, category, identifiers, measure_kind, measure_amount, pack, features, limits, address, first_seen_on, last_seen_on, needs, created_at, updated_at',
    "select {$made} + s.id, s.entity, s.party, {$made} + s.id, 'product', 'Invented serum no. ' || s.i || ' of ' || s.party % 1000, 'invented serum no. ' || s.i || ' of ' || s.party % 1000, 'Invented', 'Skin care', '[]', 'volume', 30, 1,
        '[\"Vitamin C\"]', '[]', s.address, current_date - 365, current_date, '[]', now() - interval '1 year', now() from world.sold s");
$put('strategy_rival_prices', 'id, legal_entity_id, strategy_rival_item_id, kind, amount, currency, seen_on, place, tax, base_currency, base_amount, rate_age, doubts, research_observation_id, needs, created_at, updated_at',
    "select {$made} + x.id, x.entity, {$made} + x.sold, 'list', x.amount, x.currency, x.on_day, (select place from world.strategy_rival_prices where place is not null limit 1), 'included', x.currency, x.amount, 0, '[]', {$made} + x.id * 3, '[]', x.at, x.at from world.seen x");

// Every price a reading takes leaves its evidence, and one that differs from the last a change.
$copyOf = static function (string $table, string $where, array $with, string $from) use ($columns, $bench, $put): void {
    if (! $bench->selectOne("select exists (select 1 from world.{$table} w where {$where}) as held")->held) {
        fwrite(STDERR, "{$table}: the world has none to go by\n");

        return;
    }

    $told = array_map(static fn (string $column): string => $with[$column] ?? "w.\"{$column}\"", array_keys($columns[$table]));
    $put($table, '"'.implode('", "', array_keys($columns[$table])).'"', 'select '.implode(', ', $told)." from {$from} cross join lateral (select * from world.{$table} w where {$where} order by id limit 1) w");
};
$evidenceOf = static fn (string $record): string => "w.id in (select strategy_evidence_id from world.strategy_evidence_links where record_type = '{$record}')";
$copyOf('strategy_evidence', "w.kind = 'public_observation' and ".$evidenceOf('strategy_rival_prices'), [
    'id' => "{$made} + x.id", 'legal_entity_id' => 'x.entity', 'digest' => "world.digest('e' || x.id)", 'supersedes_id' => 'null', 'created_at' => 'x.at', 'updated_at' => 'x.at',
    'observed_at' => 'x.at', 'fresh_until' => 'x.on_day + 30', 'value' => 'case when w.value is null then null else x.amount end', 'currency' => 'case when w.currency is null then null else x.currency end',
], 'world.seen x');
$copyOf('strategy_evidence_links', "w.record_type = 'strategy_rival_prices'", [
    'id' => "{$made} + x.id", 'legal_entity_id' => 'x.entity', 'strategy_evidence_id' => "{$made} + x.id", 'record_id' => "{$made} + x.id", 'created_at' => 'x.at', 'updated_at' => 'x.at',
], 'world.seen x');
$copyOf('strategy_rival_changes', "w.kind = 'price_down'", [
    'id' => "{$made} + x.id", 'legal_entity_id' => 'x.entity', 'digest' => "world.digest('c' || x.id)", 'strategy_party_id' => 'x.party', 'strategy_rival_item_id' => "{$made} + x.sold",
    'kind' => "case when x.amount < b.amount then 'price_down' else 'price_up' end", 'percent' => 'round((x.amount - b.amount) * 100 / b.amount, 2)', 'was_seen_on' => 'b.on_day', 'seen_on' => 'x.on_day',
    'told_at' => 'x.at', 'created_at' => 'x.at', 'updated_at' => 'x.at', 'joined_into_id' => 'null',
], 'world.seen x join world.seen b on b.sold = x.sold and b.l = x.l + 1 and b.amount <> x.amount');

// ── Whatever its parent did not come along for, and what the database says of itself ─────────

$gone = [];

do {
    $changed = 0;

    foreach ($filled as $table) {
        foreach ($points[$table] ?? [] as $column => $parent) {
            if (! in_array($parent, $tables, true)) {
                continue;
            }

            $orphan = "t.{$column} <> 0 and not exists (select 1 from public.{$parent} p where p.id = t.{$column})";
            // One line of a series goes with what it was about; a record of its own only loses the reference.
            $loses = $columns[$table][$column]->may && in_array($copied($table), [ONCE, BROAD], true) && ! str_contains($table, 'links');
            $did = $loses ? $bench->update("update public.{$table} t set {$column} = null where {$orphan}") : 0;
            $lost = $loses ? 0 : $bench->delete("delete from public.{$table} t where {$orphan}");
            $gone[$table] = ($gone[$table] ?? 0) + $lost;
            $changed += $did + $lost;
        }
    }
} while ($changed > 0);

// What somebody set beside each other belongs to no one company, so it is written once: a view a month over all of them.
$owner = (int) $bench->table('users')->where('is_owner', true)->min('id');

for ($view = 0; $view < $options['months'] && count($into) > 1; $view++) {
    $said = ['name' => 'Companies side by side '.($view + 1), 'state' => 'kept', 'content' => '{"note": null}', 'version' => 3];
    $id = $bench->table('strategy_group_views')->insertGetId([...$said, 'kind' => 'selection', 'language' => 'en', 'companies_count' => count($into), 'needs' => '[]', 'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
    $bench->table('strategy_group_view_members')->insert(array_map(static fn (int $company, int $at): array => ['strategy_group_view_id' => $id, 'legal_entity_id' => $company, 'position' => $at + 1], array_values($into), array_keys(array_values($into))));
    $bench->table('strategy_group_view_versions')->insert(array_map(static fn (int $version): array => [...$said, 'strategy_group_view_id' => $id, 'version' => $version, 'made_by' => $owner, 'made_at' => now()], [1, 2, 3]));
}

$bench->statement('update public.strategy_companies set is_on = true, is_paused = false, is_stopped = false, paused_until = null');
$bench->statement('drop schema world cascade');

foreach ([...$filled] as $table) {
    $bench->statement("select setval(pg_get_serial_sequence('public.{$table}', 'id'), (select max(id) from public.{$table}))");
}

$bench->commit();

// The switch of the installation is one word in its settings.
config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');
AppSetting::set('strategy.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => 1, 'reason' => 'Invented for the measurement'], 'strategy');

foreach ([...$filled] as $table) {
    $bench->statement("vacuum analyze {$table}");
}

ksort($written);

foreach ($written as $table => $one) {
    printf("  %-36s %9s rows%s\n", $table, number_format($one['wrote'] - ($gone[$table] ?? 0)), $one['met'] + ($gone[$table] ?? 0) > 0 ? '   ('.number_format($one['met'] + ($gone[$table] ?? 0)).' left out)' : '');
}

printf("%s rows of the center in %d companies, %.0f s\n", number_format(array_sum(array_column($written, 'wrote')) - array_sum($gone)), count($into), microtime(true) - $started);
