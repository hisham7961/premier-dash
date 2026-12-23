<?php

declare(strict_types=1);

/**
 * Put a legal centre's records over a benchmark mirror, in the number a group of companies has.
 *
 * `tools/screens/demo/legal.php` writes an invented legal world the way people write one: through the
 * registries, with two people behind every approval. It is right in every detail and small. This takes
 * that world, once, and repeats what belongs to a company:
 *
 *   - `--groups` times over, each time as companies of their own. The first group belongs to the
 *     companies of the first Odoo connection, the second to those of the second, and the others to no
 *     Odoo account at all, which is how a company looks that is entered by hand;
 *   - `--depth` times inside each company, for the registers that grow with the years. A duty, a paper,
 *     a risk, a case, a letter and what hangs from each are repeated; who the company is, is not;
 *   - `--package` times deeper still in the first company, for the registers a package of evidence is
 *     made of, because one company with a large one is what has to be timed, and not all of them.
 *
 * The law, the packs and the people are there once, as they are in a real installation. What is about a
 * product or a partner goes to one that the company it comes to has in its mirror, each copy to another:
 * the invented world sells other things than the benchmark trade does. What is about one invoice stays behind.
 *
 * EVERY RECORD IS INVENTED, the law included, and none of it can leave: the script writes only into a
 * database whose name says `bench` or `perf`, and there is no switch that lifts this.
 *
 * It reads the shape of the tables from the database itself, so a table added next year comes along.
 * Like `pg_restore --disable-triggers` it needs an account that may set `session_replication_role`,
 * because rows that name each other cannot be written one table after the other. Every reference is
 * checked again at the end: a row whose parent did not come along is left out, and it says how many.
 *
 * USAGE
 * -----
 *   php tools/bench/dataset.php --database=premier_bench
 *   php tools/bench/second-connection.php --database=premier_bench
 *   php tools/bench/legal-records.php --database=premier_bench --world=pd_demo                                      # seconds
 *   php tools/bench/legal-records.php --database=premier_bench --world=pd_demo --groups=4 --depth=20 --package=25   # the published size
 */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

$options = [
    'database' => 'premier_bench',
    /** A database `tools/screens/demo/legal.php` has filled, on the same release. */
    'world' => 'pd_demo',
    'groups' => 4,
    'depth' => 3,
    'package' => 10,
    /** The account that loads. Reading and measuring go on as the application's own. */
    'username' => 'postgres',
    'password' => '',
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
    $stop("Refused: \"{$options['database']}\" is not the name of a benchmark database, and this writes invented law.");
}

$given = config('database.connections.pgsql');
config([
    'database.connections.world' => [...$given, 'database' => $options['world']],
    'database.connections.bench' => [...$given, 'database' => $options['database'], 'username' => $options['username'], 'password' => $options['password']],
]);
$world = DB::connection('world');
$bench = DB::connection('bench');
[$groups, $depth, $wide] = [$options['groups'], $options['depth'], $options['depth'] * $options['package']];

$release = 'select string_agg(migration, chr(10) order by migration) as said from migrations';

if ($world->selectOne($release)->said !== $bench->selectOne($release)->said) {
    $stop("{$options['world']} and {$options['database']} stand on different releases. Bring both to this one with php artisan premier:upgrade.");
}

if ($bench->selectOne('select exists (select 1 from legal_entities) as held')->held) {
    $stop("{$options['database']} holds legal records already.");
}

// ── What comes along ─────────────────────────────────────────────────────────────────────────

/** Tables of the legal centre that do not say so by naming a legal entity. */
const LEGAL = '/^(legal_|country_pack|tax_treat|sanctions_|compliance_|cross_border_|expansion_|intercompany_|related_part|product_(claim|compl|form|imp|lab|mark|part|rec|saf|site|adv)|supply_|transfer_)/';

/** What stands beside them: the places, the people and what they decided. */
const BESIDE = ['jurisdictions', 'users', 'approvals', 'approval_events', 'ai_attachments', 'books_audit_methods', 'books_audit_sweeps', 'books_audit_units', 'books_audit_findings', 'company_mailboxes'];

/** What the mirror has already, and in no fewer: any one of them does for a record that is about one. */
const MIRRORED = ['products', 'partners'];

/** Kept out: a file somebody made, and what a person was told, are not records of the centre. */
const LEFT = ['report_exports', 'notifications', 'notification_deliveries', 'saved_analyses'];

/** The registers that grow with the years. Everything else is there once in each company. */
const DEEP = [
    'ai_attachments', 'approval_events', 'approvals', 'audit_logs', 'compliance_assessments', 'compliance_control_exceptions',
    'compliance_control_tests', 'compliance_controls', 'compliance_evidence', 'compliance_record_amounts', 'compliance_record_deadlines',
    'compliance_record_links', 'compliance_records', 'compliance_requirements', 'legal_case_risks', 'legal_cases', 'legal_correspondence',
    'legal_correspondence_drafts', 'legal_correspondence_events', 'legal_correspondence_requirements', 'legal_costs',
    'legal_document_decisions', 'legal_document_extractions', 'legal_document_findings', 'legal_documents', 'legal_entity_changes',
    'legal_evidence_requests', 'legal_monitoring_findings', 'legal_monitoring_runs', 'legal_obligation_contributions', 'legal_obligation_escalations',
    'legal_obligation_evaluations', 'legal_obligation_evidence', 'legal_obligation_exceptions', 'legal_obligation_overrides', 'legal_obligations',
    'legal_risk_evidence', 'legal_risks',
    'product_adverse_events', 'product_claim_verdicts', 'product_claims', 'product_compliance_profiles', 'product_compliance_records',
    'product_formulation_ingredients', 'product_formulations', 'product_import_restrictions', 'product_labels', 'product_market_parties',
    'product_recall_batches', 'product_recall_events', 'product_recall_markets', 'product_recall_texts', 'product_recalls', 'product_safety_documents',
    'product_site_certificate_coverages',
];

/** The registers a package of evidence holds. */
const PACKAGE = [
    'compliance_assessments', 'compliance_control_exceptions', 'compliance_control_tests', 'compliance_controls', 'compliance_evidence',
    'compliance_record_amounts', 'compliance_record_deadlines', 'compliance_record_links', 'compliance_records', 'compliance_requirements',
];

$columns = [];

foreach ($bench->select("select table_name as t, column_name as c, is_nullable = 'YES' as may, data_type as type, character_maximum_length as room
    from information_schema.columns join information_schema.tables using (table_schema, table_name)
    where table_schema = 'public' and table_type = 'BASE TABLE' and is_generated = 'NEVER' order by table_name, ordinal_position") as $row) {
    $columns[$row->t][$row->c] = $row;
}

/** Where a column points: [table][column] => table. A pair names the row and whose it is; the row is what is followed. */
$points = [];

foreach ($bench->select("select c.conrelid::regclass::text as t, a.attname as c, c.confrelid::regclass::text as parent
    from pg_constraint c
    join unnest(c.conkey, c.confkey) as k(mine, theirs) on true
    join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.mine
    join pg_attribute b on b.attrelid = c.confrelid and b.attnum = k.theirs
    where c.contype = 'f' and b.attname = 'id'") as $row) {
    $points[$row->t][$row->c] = $row->parent;
}

// Whose a row is may be held only together with what it hangs from, in a key of two columns.
foreach (['legal_entity_id' => 'legal_entities', 'company_id' => 'companies'] as $column => $parent) {
    foreach (array_keys($columns) as $table) {
        if (isset($columns[$table][$column])) {
            $points[$table][$column] ??= $parent;
        }
    }
}

$tables = array_values(array_filter(array_keys($columns), static fn (string $table): bool => ! in_array($table, LEFT, true)
    && (isset($columns[$table]['legal_entity_id']) || in_array($table, BESIDE, true) || preg_match(LEGAL, $table) === 1)
    && ($table === 'legal_entity_companies' || ! isset($columns[$table]['odoo_connection_id']))
    && isset($columns[$table]['id'])));

// ── The world, beside the tables it goes into ────────────────────────────────────────────────

// In one piece: a load that breaks off leaves the database as it found it.
$started = microtime(true);
$bench->beginTransaction();
$bench->statement("set local session_replication_role = 'replica'");
$bench->statement('create schema world');
$bench->statement('create table world.company_of (g integer, was bigint, id bigint, odoo_connection_id bigint)');

$were = $world->select('select id from companies order by id');
$are = $bench->select('select id, odoo_connection_id from companies order by odoo_connection_id, id');

foreach ($are as $at => $company) {
    if (isset($were[$at % count($were)]) && intdiv($at, count($were)) < $groups) {
        $bench->insert('insert into world.company_of values (?, ?, ?, ?)', [intdiv($at, count($were)), $were[$at % count($were)]->id, $company->id, $company->odoo_connection_id]);
    }
}

// The first product of the world stands for the first of each company here, and so on.
foreach (MIRRORED as $mirrored) {
    $bench->statement("create table world.{$mirrored}_were (was bigint primary key, place integer not null)");
    $bench->statement("create table world.{$mirrored}_are (company bigint, place integer, id bigint not null, primary key (company, place))");
    $bench->insert("insert into world.{$mirrored}_were select id::bigint, place - 1 from json_to_recordset(?::json) as w(id bigint, place integer)", [
        $world->selectOne("select coalesce(json_agg(json_build_object('id', id, 'place', place)), '[]') as said from (select id, row_number() over (order by id) as place from {$mirrored}) t")->said,
    ]);
    $bench->insert("insert into world.{$mirrored}_are
        select m.id, row_number() over (partition by m.id order by o.id) - 1, o.id from public.{$mirrored} o
        join world.company_of m on m.odoo_connection_id = o.odoo_connection_id and coalesce(o.company_id, m.id) = m.id");
}

$filled = [];

foreach ($tables as $table) {
    $rows = $world->selectOne("select count(*) as held, coalesce(json_agg(t), '[]') as said from {$table} t");

    if ((int) $rows->held > 0) {
        $bench->statement("create table world.{$table} (like public.{$table})");
        $bench->insert("insert into world.{$table} select * from json_populate_recordset(null::public.{$table}, ?::json)", [$rows->said]);
        $bench->statement("alter table world.{$table} add column of_a_company boolean not null default false, add primary key (id)");
        $filled[] = $table;
    }
}

// The demonstration has a policy under which every file waits until somebody lets it go. Waiting for a
// person has no speed, so that policy stays behind, and what hangs from it goes the way of every orphan.
if (in_array('legal_guardrail_policies', $filled, true)) {
    $bench->delete("delete from world.legal_guardrail_policies where operation = 'export.produce'");
}

// A row is a company's where it says so, or where what it hangs from is one's.
foreach ($filled as $table) {
    $says = array_intersect(['legal_entity_id', 'company_id'], array_keys($columns[$table]));

    if ($table === 'legal_entities') {
        $bench->statement('update world.legal_entities set of_a_company = true');
    } elseif ($says !== [] && $table !== 'users') {
        $bench->statement("update world.{$table} set of_a_company = true where coalesce(".implode(', ', $says).') is not null');
    }
}

do {
    $moved = 0;

    foreach ($filled as $table) {
        foreach (($columns[$table]['legal_entity_id']->may ?? true) ? $points[$table] ?? [] : [] as $column => $parent) {
            if (in_array($parent, $filled, true)) {
                $moved += $bench->update("update world.{$table} c set of_a_company = true from world.{$parent} p where p.id = c.{$column} and p.of_a_company and not c.of_a_company");
            }
        }
    }
} while ($moved > 0);

/** The tables with a row of a company in them. The law and the people are nobody's. */
$owned = ['companies', ...array_filter($filled, static fn (string $table): bool => (bool) $bench->selectOne("select exists (select 1 from world.{$table} where of_a_company) as held")->held)];

// ── Written, group by group ──────────────────────────────────────────────────────────────────

/** Far enough apart that no copy meets another, and no copy meets what the mirror has. */
const APART = 1_000_000;

$deep = array_values(array_intersect(DEEP, $filled));
$packed = array_values(array_intersect(PACKAGE, $deep));
$first = (int) $world->selectOne('select min(legal_entity_id) as id from legal_entity_companies')->id;
$shift = static fn (string $table): string => match (true) {
    in_array($table, $packed, true) => "(g * {$wide} + k)",
    in_array($table, $deep, true) => "(g * {$wide} + k % {$depth})",
    default => "(g * {$wide})",
};

/** What the database had before: the trail of its own installation, and nobody's records. */
$ahead = [];

foreach ($filled as $table) {
    $ahead[$table] = $table === 'users' ? 0 : (int) $bench->selectOne("select coalesce(max(id), 0) as id from public.{$table}")->id;
}

/** The number a row of `$parent` has in this copy, for the number it had. */
$numbered = static fn (string $parent, string $was): string => match (true) {
    $parent === 'companies' => "(select m.id from world.company_of m where m.g = g.g and m.was = {$was})",
    $parent === 'odoo_connections' => '(select m.odoo_connection_id from world.company_of m where m.g = g.g and m.was = w.company_id)',
    in_array($parent, $filled, true) => "(select p.id + {$ahead[$parent]} + case when p.of_a_company then {$shift($parent)} * ".APART." else 0 end from world.{$parent} p where p.id = {$was})",
    default => 'null::bigint',
};

/** The product or partner this copy is about, of the company it comes to: another for each copy, and none where there is no Odoo. */
$its = static function (string $table, string $column, string $mirrored) use ($columns, $deep, $depth, $numbered): string {
    $whose = isset($columns[$table]['company_id']) ? 'w.company_id' : '(select min(l.company_id) from world.legal_entity_companies l where l.legal_entity_id = w.legal_entity_id)';
    $copy = in_array($table, $deep, true) ? "k % {$depth}" : '0';

    return "(select a.id from world.{$mirrored}_were b join world.{$mirrored}_are a on a.place = b.place + ({$copy}) * (select count(*) from world.{$mirrored}_were)
        where b.was = w.{$column} and a.company = ".$numbered('companies', $whose).')';
};

/** The table a record is named by, whether by its class or by a word. */
$named = static function (string $type) use ($filled): ?string {
    $table = str_contains($type, '\\') ? (class_exists($type) ? (new $type)->getTable() : null) : Str::plural($type);

    return in_array($table, $filled, true) ? $table : null;
};

$total = 0;

foreach ($filled as $table) {
    $apart = null;
    $grows = in_array($table, $deep, true);

    // Two copies that would read alike differ in the last word of whatever has to be told apart.
    foreach (! in_array($table, $owned, true) ? [] : $bench->select('select i.indexrelid, array(select a.attname::text from pg_attribute a where a.attrelid = i.indrelid and a.attnum = any(i.indkey::int[]) order by array_position(i.indkey::int[], a.attnum::int)) as cols, pg_get_expr(i.indexprs, i.indrelid) as worked_out
        from pg_index i where i.indrelid = ?::regclass and i.indisunique and not i.indisprimary', ['public.'.$table]) as $index) {
        $keys = array_filter([...explode(',', trim($index->cols, '{}')), ...array_filter(array_keys($columns[$table]), static fn (string $column): bool => preg_match('/\b'.$column.'\b/', (string) $index->worked_out) === 1)]);
        $told = array_filter($keys, static fn (string $key): bool => $key === 'id' || in_array($points[$table][$key] ?? '', [...$deep, ...MIRRORED], true)
            || (! $grows && ($key === 'subject_id' || in_array($points[$table][$key] ?? '', $owned, true)))
            // Empty here, and nothing is the same as nothing.
            || (isset($points[$table][$key]) && ! in_array($points[$table][$key], [...$filled, 'companies', 'odoo_connections', 'users'], true)));
        $words = array_filter($keys, static fn (string $key): bool => str_starts_with($columns[$table][$key]->type ?? '', 'character'));

        if ($told === [] && $words === []) {
            $stop("{$table} has to be told apart by ".implode(', ', $keys).', which no word can do. Take it out of DEEP.');
        }

        $apart ??= $told === [] ? end($words) : null;
    }

    $chosen = [];
    $needed = [];
    $elsewhere = [];

    foreach ($columns[$table] as $column => $about) {
        $parent = $points[$table][$column] ?? null;
        $chosen[$column] = match (true) {
            $column === 'id' => "w.id + {$ahead[$table]} + case when w.of_a_company then {$shift($table)} * ".APART.' else 0 end',
            $column === 'seal' => 'null',
            $table === 'legal_entities' && in_array($column, ['name', 'name_ar'], true) => "w.{$column} || case when g > 0 then ' (' || g + 1 || ')' else '' end",
            $column === 'subject_id' && isset($columns[$table]['subject_type']) => (static function () use ($world, $table, $named, $numbered, $about): string {
                $cases = '';

                foreach ($world->select("select distinct subject_type as type from {$table} where subject_type is not null and subject_id is not null") as $row) {
                    $cases .= ($parent = $named($row->type)) === null ? '' : " when '".$row->type."' then ".$numbered($parent, 'w.subject_id::bigint');
                }

                return $cases === '' ? 'w.subject_id' : "(case w.subject_type{$cases} end)::{$about->type}";
            })(),
            in_array($parent, MIRRORED, true) => $its($table, $column, $parent),
            $parent !== null && $parent !== 'users' => $numbered($parent, 'w.'.$column),
            // The digest of a link or a file has one length, and only another digest takes its place.
            $column === $apart && $about->type === 'character' && $about->room === 64 => "case when w.of_a_company and g + k > 0 then encode(sha256(convert_to(w.{$column} || '~' || {$shift($table)}, 'UTF8')), 'hex') else w.{$column} end",
            $column === $apart => "case when w.of_a_company and g + k > 0 then left(w.{$column}, ".($about->room - 6).") || '~' || {$shift($table)} else w.{$column} end",
            default => 'w.'.$column,
        };

        if ($parent !== null && ! $about->may) {
            $needed[] = "x.{$column} is not null";
        }

        // What is about one document of the mirror is not about any document of this one.
        if ($table !== 'users' && $parent !== null && ! in_array($parent, [...$filled, ...MIRRORED, 'companies', 'odoo_connections', 'users'], true)) {
            $elsewhere[] = " and w.{$column} is null";
        }
    }

    // What is about an Odoo company and nothing else goes where such a company is.
    $about = isset($columns[$table]['company_id']) && $table !== 'users'
        ? ' and (w.company_id is null or '.(match (true) {
            isset($columns[$table]['scope_kind']) => "w.scope_kind <> 'company' or ",
            isset($columns[$table]['legal_entity_id']) => 'w.legal_entity_id is not null or ',
            default => '',
        }).$chosen['company_id'].' is not null)'
        : '';
    $names = implode(', ', array_keys($chosen));
    $values = implode(', ', array_map(static fn (string $column, string $value): string => "{$value} as {$column}", array_keys($chosen), $chosen));
    $copies = in_array($table, $packed, true) ? $wide : ($grows ? $depth : 1);
    $further = $copies > $depth ? " and (k.k < {$depth} or (g.g = 0 and w.legal_entity_id = {$first}))" : '';
    $written = $bench->affectingStatement("insert into public.{$table} ({$names})
        select {$names} from (
            select {$values}
            from world.{$table} w
            cross join generate_series(0, {$groups} - 1) as g(g)
            cross join generate_series(0, {$copies} - 1) as k(k)
            where (w.of_a_company or (g.g = 0 and k.k = 0)){$further}{$about}".implode('', $elsewhere).($table === 'users' ? ' and w.id not in (select id from public.users)' : '').'
        ) x'.($needed === [] ? '' : ' where '.implode(' and ', $needed)));

    $total += $written;
    printf("  %-42s %8s rows\n", $table, number_format($written));
}

// ── Whatever its parent did not come along for ───────────────────────────────────────────────

$left = [];

/** The reference let go of, or the row with it where its table does not let it stand without one. */
$letGo = static function (string $table, string $column, string $orphan) use ($bench): array {
    try {
        return [$bench->transaction(static fn (): int => $bench->update("update public.{$table} t set {$column} = null where {$orphan}")), 0];
    } catch (QueryException $e) {
        if ($e->getCode() !== '23514') {
            throw $e;
        }

        return [0, $bench->delete("delete from public.{$table} t where {$orphan}")];
    }
};

do {
    $changed = 0;

    foreach ($filled as $table) {
        foreach ($points[$table] ?? [] as $column => $parent) {
            $orphan = "{$column} is not null and not exists (select 1 from public.{$parent} p where p.id = t.{$column})";
            // A row that belongs to a company through this alone goes with it. Another only loses the reference.
            $alone = match (true) {
                ! $columns[$table][$column]->may => '',
                ! in_array($parent, $owned, true) || $table === 'users' => null,
                ! isset($columns[$table]['legal_entity_id']) => '',
                default => $columns[$table]['legal_entity_id']->may ? ' and legal_entity_id is null' : null,
            };
            $gone = $alone === null ? 0 : $bench->delete("delete from public.{$table} t where {$orphan}{$alone}");
            [$let, $with] = $columns[$table][$column]->may ? $letGo($table, $column, $orphan) : [0, 0];
            $left[$table] = ($left[$table] ?? 0) + $gone + $with;
            $changed += $gone + $with + $let;
        }
    }
} while ($changed > 0);

// Every key as the database states it, those of two columns as a whole: nothing held them while the rows
// were written.
foreach ($bench->select("select c.conname as name, c.conrelid::regclass::text as t, c.confrelid::regclass::text as parent,
        (select string_agg(format('p.%I = t.%I', b.attname, a.attname), ' and ' order by k.at) from unnest(c.conkey, c.confkey) with ordinality as k(mine, theirs, at)
            join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.mine join pg_attribute b on b.attrelid = c.confrelid and b.attnum = k.theirs) as same,
        (select string_agg(format('t.%I is not null', a.attname), ' and ') from unnest(c.conkey) as k(mine) join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.mine) as said
    from pg_constraint c where c.contype = 'f'") as $key) {
    if (in_array($key->t, $filled, true) && ($wrong = (int) $bench->selectOne("select count(*) as n from public.{$key->t} t where {$key->said} and not exists (select 1 from public.{$key->parent} p where {$key->same})")->n) > 0) {
        $stop("{$key->t}: {$wrong} rows break {$key->name}. Nothing was written.");
    }
}

foreach ($filled as $table) {
    $bench->statement("select setval(pg_get_serial_sequence('public.{$table}', 'id'), (select max(id) from public.{$table}))");
}

// An adviser from outside is one by the role they hold, and those roles are in every database.
foreach ($world->select('select u.id, r.key from users u join roles r on r.id = u.role_id') as $person) {
    $bench->update('update public.users set role_id = (select id from public.roles where key = ?) where id = ? and role_id is null', [$person->key, $person->id]);
}

$bench->statement('drop schema world cascade');
$bench->commit();
$bench->statement('vacuum analyze');

foreach (array_filter($left) as $table => $rows) {
    printf("  %-42s %8s left out, for want of what they belong to\n", $table, number_format($rows));
}

printf("\n%s rows in %d tables, %s left out. %d legal entities, %d of them linked to %d companies of %d Odoo accounts. %.1fs\n",
    number_format($total - array_sum($left)), count($filled), number_format(array_sum($left)),
    $bench->selectOne('select count(*) as n from legal_entities')->n,
    $bench->selectOne('select count(distinct legal_entity_id) as n from legal_entity_companies')->n,
    $bench->selectOne('select count(distinct company_id) as n from legal_entity_companies')->n,
    $bench->selectOne('select count(distinct odoo_connection_id) as n from legal_entity_companies')->n,
    microtime(true) - $started);
