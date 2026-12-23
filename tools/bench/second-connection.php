<?php

declare(strict_types=1);

/**
 * Copy a benchmark mirror into a SECOND Odoo connection, keeping every Odoo id.
 *
 * V3 §48: *"Benchmark V3 with multiple Odoo connections and companies. Use synthetic datasets
 * containing overlapping Odoo IDs between connections."*
 *
 * That last sentence is the whole point of this script. A benchmark whose two accounts use
 * different Odoo ids proves nothing about a schema that keys on ids: every isolation predicate
 * could be missing and the figures would still come out right. So this makes a second account
 * whose `odoo_id` values are **exactly** the first one's — the same company 1, the same partner
 * 4,312, the same invoice 90,001 — and leaves the local primary keys to tell them apart.
 *
 * ## How
 *
 * Generically, from the schema itself rather than from a list someone has to maintain:
 *
 *   1. Every table carrying an `odoo_connection_id` is in the copy set.
 *   2. Within a table, a column is offset when it is a foreign key **into the copy set** — the
 *      database's own `information_schema` says which, so a column added next year is handled
 *      without editing this file. `id` is offset too.
 *   3. `odoo_connection_id` becomes the new connection. Everything else, `odoo_id` included,
 *      is copied byte for byte.
 *   4. Tables are loaded parents first, by a topological sort of those same foreign keys.
 *
 * A column referencing a table OUTSIDE the copy set — `companies.profile_confirmed_by` points at
 * `users` — is left alone, because the row it points at is not being copied.
 *
 * ## What it is not
 *
 * It is not a sync, and nothing here goes near Odoo. It is not a fixture the test suite asserts
 * against. It exists so that `tools/bench/api.php` can measure what the isolation predicates cost
 * when there is a second account's worth of rows sitting in every table with colliding ids.
 *
 * USAGE
 * -----
 *   php tools/bench/dataset.php --database=premier_bench --fresh
 *   php tools/bench/second-connection.php --database=premier_bench --fresh
 *
 * `--fresh` removes the second connection and everything hanging off it before copying, so the
 * script can be run twice without doubling it again.
 */

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

use Illuminate\Support\Facades\DB;

// ── Options ──────────────────────────────────────────────────────────────────────────────────

$options = [
    'database' => 'premier_bench',
    'from' => 1,              // the connection to copy
    'to' => 2,                // the connection to create
    'offset' => 20000000,     // added to every local key, so the two sets cannot collide
    'fresh' => false,
    'force' => false,
];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)(?:=(.*))?$/', $argument, $matches)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $name = $matches[1];
    $value = $matches[2] ?? null;

    if (! array_key_exists($name, $options)) {
        fwrite(STDERR, "Unknown option: --{$name}\n");
        exit(1);
    }

    if (is_bool($options[$name])) {
        $options[$name] = true;

        continue;
    }

    if ($value === null || $value === '') {
        fwrite(STDERR, "--{$name} needs a value.\n");
        exit(1);
    }

    $options[$name] = is_int($options[$name]) ? (int) $value : $value;
}

$database = (string) $options['database'];

// Same blunt guard as the generator: this script writes millions of rows and deletes a whole
// connection's worth on `--fresh`. The database name has to say what it is.
if (! $options['force'] && ! preg_match('/bench|perf/i', $database)) {
    fwrite(STDERR, <<<TEXT
    Refusing to write to "{$database}".

    This script bulk-copies the mirror tables. Point it at a database whose name contains
    "bench" or "perf", or pass --force if you are certain.

    TEXT);
    exit(1);
}

if (app()->environment('production') && ! $options['force']) {
    fwrite(STDERR, "Refusing to run with APP_ENV=production.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $database]);
DB::purge('pgsql');

$db = DB::connection('pgsql');
$from = (int) $options['from'];
$to = (int) $options['to'];
$offset = (int) $options['offset'];

if ($from === $to) {
    fwrite(STDERR, "--from and --to must differ.\n");
    exit(1);
}

// ── What is in the copy set ──────────────────────────────────────────────────────────────────

/** @var list<string> $tables */
$tables = array_map(
    static fn (object $row): string => $row->table_name,
    $db->select(<<<'SQL'
        select table_name
        from information_schema.columns
        where table_schema = 'public' and column_name = 'odoo_connection_id'
        order by table_name
        SQL),
);

$inSet = array_flip($tables);

// ── The foreign keys, read from the database rather than from memory ─────────────────────────

/** @var array<string, array<string, string>> $references  table => column => referenced table */
$references = [];

// From the catalogue and not from `information_schema`, whose joins take half a minute over a schema of
// this size. A key of two columns names both, each with the table it points into.
foreach ($db->select(<<<'SQL'
    select c.conrelid::regclass::text as table_name, a.attname as column_name, c.confrelid::regclass::text as referenced
    from pg_constraint c
    cross join unnest(c.conkey) as k(mine)
    join pg_attribute a on a.attrelid = c.conrelid and a.attnum = k.mine
    where c.contype = 'f' and c.connamespace = 'public'::regnamespace
    order by c.conrelid, array_length(c.conkey, 1) desc, c.oid
    SQL) as $row) {
    $references[$row->table_name][$row->column_name] = $row->referenced;
}

// ── Load order: parents before children ──────────────────────────────────────────────────────

$order = [];
$placed = [];
$guard = 0;

while (count($order) < count($tables)) {
    $progressed = false;

    foreach ($tables as $table) {
        if (isset($placed[$table])) {
            continue;
        }

        $waiting = false;

        foreach ($references[$table] ?? [] as $column => $referenced) {
            // A self-reference cannot block the table itself, and a table outside the copy
            // set is already there.
            if ($referenced === $table || ! isset($inSet[$referenced]) || isset($placed[$referenced])) {
                continue;
            }

            $waiting = true;
            break;
        }

        if ($waiting) {
            continue;
        }

        $order[] = $table;
        $placed[$table] = true;
        $progressed = true;
    }

    if (! $progressed) {
        // A cycle among the mirror tables. Nothing in this schema has one, and if one appears
        // the honest answer is to say so rather than to load in an order that will fail.
        $remaining = implode(', ', array_values(array_diff($tables, array_keys($placed))));
        fwrite(STDERR, "Cannot order these tables — a foreign-key cycle among: {$remaining}\n");
        exit(1);
    }

    if (++$guard > 100) {
        fwrite(STDERR, "Ordering did not settle.\n");
        exit(1);
    }
}

// ── Clear the target connection ──────────────────────────────────────────────────────────────

echo "Second connection: {$from} → {$to}, keys offset by ".number_format($offset)."\n\n";

if ($options['fresh']) {
    echo "Clearing connection {$to}\n";

    // Before the mirror loop: `companies` is IN the copy set, and a threshold row still pointing
    // at one of its rows makes that delete fail on the foreign key rather than cascade.
    $settingsGone = $db->table('inventory_thresholds')
        ->whereIn('company_id', static function ($query) use ($to): void {
            $query->select('id')->from('companies')->where('odoo_connection_id', $to);
        })
        ->delete();

    if ($settingsGone > 0) {
        printf("  %-34s %s rows\n", 'inventory_thresholds', number_format($settingsGone));
    }

    foreach (array_reverse($order) as $table) {
        $gone = $db->table($table)->where('odoo_connection_id', $to)->delete();

        if ($gone > 0) {
            printf("  %-34s %s rows\n", $table, number_format($gone));
        }
    }

    $db->table('odoo_connections')->where('id', $to)->delete();
    echo "\n";
}

if ($db->table('odoo_connections')->where('id', $to)->exists()) {
    fwrite(STDERR, "Connection {$to} already exists. Pass --fresh to replace it.\n");
    exit(1);
}

// ── The connection itself ────────────────────────────────────────────────────────────────────

$source = $db->table('odoo_connections')->where('id', $from)->first();

if ($source === null) {
    fwrite(STDERR, "Connection {$from} does not exist. Run dataset.php first.\n");
    exit(1);
}

$row = (array) $source;
$row['id'] = $to;
$row['name'] = $row['name'].' B';
$row['base_url'] = 'https://benchmark-b.invalid';
$row['database_name'] = 'bench_b';

$db->table('odoo_connections')->insert($row);

echo "Copying\n";

$started = microtime(true);
$total = 0;

foreach ($order as $table) {
    $columns = array_map(
        static fn (object $c): string => $c->column_name,
        $db->select(<<<'SQL'
            select column_name
            from information_schema.columns
            where table_schema = 'public' and table_name = ?
              and is_generated = 'NEVER' and identity_generation is null
            order by ordinal_position
            SQL, [$table]),
    );

    if ($columns === []) {
        continue;
    }

    $select = [];

    foreach ($columns as $column) {
        $referenced = $references[$table][$column] ?? null;

        if ($column === 'odoo_connection_id') {
            $select[] = (string) $to;

            continue;
        }

        if ($column === 'id' || ($referenced !== null && isset($inSet[$referenced]))) {
            // NULL + offset is NULL, which is what an absent parent should stay.
            $select[] = "\"{$column}\" + {$offset}";

            continue;
        }

        $select[] = "\"{$column}\"";
    }

    $into = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $columns));
    $from_ = implode(', ', $select);

    $at = microtime(true);
    $copied = $db->affectingStatement(
        "insert into \"{$table}\" ({$into}) select {$from_} from \"{$table}\" where odoo_connection_id = ?",
        [$from],
    );
    $took = microtime(true) - $at;

    $total += $copied;

    if ($copied > 0) {
        printf("  %-34s %12s rows  %6.2fs\n", $table, number_format($copied), $took);
    }
}

// ── Local settings that follow a company ─────────────────────────────────────────────────────
//
// `inventory_thresholds` is the one table outside the copy set that the benchmark needs copied.
// It holds the owner's own reorder settings — low-stock level, service level, lead time — keyed
// by company, product, brand or supplier, and it carries no `odoo_connection_id` because it
// mirrors nothing. Smart Reorder starts from `on hand <= threshold`, so without this the second
// connection has no low-stock list and `/analytics/reorder` measures an empty set for half the
// companies in the database.
//
// Named rather than discovered: a rule as broad as "every table with a company_id" would sweep
// in saved reports, reorder decisions, cash-flow assumptions and the rest of the owner's working
// state, which has no business being duplicated.

$settings = 'inventory_thresholds';

$columns = array_map(
    static fn (object $c): string => $c->column_name,
    $db->select(<<<'SQL'
        select column_name
        from information_schema.columns
        where table_schema = 'public' and table_name = ?
          and is_generated = 'NEVER' and identity_generation is null
        order by ordinal_position
        SQL, [$settings]),
);

if ($columns !== []) {
    $select = [];

    foreach ($columns as $column) {
        $referenced = $references[$settings][$column] ?? null;

        $select[] = ($column === 'id' || ($referenced !== null && isset($inSet[$referenced])))
            ? "\"{$column}\" + {$offset}"
            : "\"{$column}\"";
    }

    $copied = $db->affectingStatement(sprintf(
        'insert into "%s" (%s) select %s from "%s" where company_id in (select id from companies where odoo_connection_id = ?)',
        $settings,
        implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $columns)),
        implode(', ', $select),
        $settings,
    ), [$from]);

    $total += $copied;
    printf("  %-34s %12s rows  (local settings)\n", $settings, number_format($copied));
}

// ── Sequences ────────────────────────────────────────────────────────────────────────────────
//
// Every copied key is past the sequence that minted the original, so the next insert into any of
// these tables would collide. Nothing in the benchmark inserts, but a database left in that state
// is a trap for whoever opens it next.

echo "\nSequences\n";

foreach ($order as $table) {
    $sequence = $db->selectOne('select pg_get_serial_sequence(?, ?) as name', [$table, 'id'])?->name;

    if ($sequence === null) {
        continue;
    }

    $max = $db->selectOne("select coalesce(max(id), 0) as m from \"{$table}\"")?->m ?? 0;
    $db->statement('select setval(?, ?)', [$sequence, max(1, (int) $max)]);
}

echo "  reset to the highest key in each table\n";

// ── The owner can see both ───────────────────────────────────────────────────────────────────
//
// `api.php` signs in as the bench owner, and an owner reaches every active company by
// construction, so there is no access row to write. Stated here because its absence looks like
// an oversight otherwise.

// The copy brought a second connection's worth of exchange rates with it, and the rate calendar
// is built from the rate table. Leaving it as it was would have every money query fall back to
// the per-day PHP fold for the new connection — see the long note in `dataset.php`.

echo "\nRate calendar\n";

$at = microtime(true);
$calendar = App\Domain\Money\RateCalendar::make()->rebuild();
printf(
    "  rebuilt %s rows %27.2fs\n",
    number_format((int) ($calendar['rows'] ?? 0)),
    microtime(true) - $at,
);

echo "\nAnalysing\n";
$at = microtime(true);
$db->statement('vacuum analyze');
printf("  vacuum analyze %38.2fs\n", microtime(true) - $at);

$companies = $db->table('companies')->where('odoo_connection_id', $to)->count();
$collisions = $db->selectOne(<<<'SQL'
    select count(*) as n
    from (
        select odoo_id from companies where odoo_connection_id = ?
        intersect
        select odoo_id from companies where odoo_connection_id = ?
    ) as both_of_them
    SQL, [$from, $to])?->n ?? 0;

printf(
    "\nCopied %s rows into connection %d in %.1fs — %d companies, %d of whose Odoo ids collide with connection %d.\n",
    number_format($total),
    $to,
    microtime(true) - $started,
    $companies,
    $collisions,
    $from,
);
