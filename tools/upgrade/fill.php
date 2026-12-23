<?php

declare(strict_types=1);

/**
 * Put invented records into every table that has none, so that a migration meets some.
 *
 *   php tools/upgrade/fill.php DATABASE
 *
 * A migration that runs over empty tables has shown little: what stops one is a record. These obey the
 * database and nothing else. Its types, keys and checks are read from it, a value is tried, and where a
 * check refuses the record another is tried in its place. So they mean nothing, and nobody is meant to
 * look at them. The same database is filled the same way each time.
 *
 * It ends by naming the tables no record was found for, because those the rehearsal says nothing about.
 */
require __DIR__.'/connect.php';

/** How many records a table is given, and how often one is tried before the table is left empty. */
const WANTED = 2;
const TRIES = 600;

/**
 * What a record may be tied to, where the database allows more than the platform does. The question
 * whether planned cash is agreed is behind that plan and nothing else, and the way back takes it away.
 */
const TIED_TO = ['approvals' => "operation <> 'finance.planned_cash.approve'"];

mt_srand(20261223);

$pdo = rehearsal((string) ($argv[1] ?? ''));
$all = static function (string $sql) use ($pdo): array {
    return $pdo->query($sql)->fetchAll();
};

// ── What the database asks of a record ───────────────────────────────────────────────────────

$columns = $keys = $checks = [];

foreach ($all("select table_name, column_name, data_type, is_nullable, column_default, is_identity, is_generated, character_maximum_length as longest
    from information_schema.columns where table_schema = 'public' order by ordinal_position") as $c) {
    $columns[$c['table_name']][$c['column_name']] = $c;
}

$named = static fn (string $of, string $by): string => "(select json_agg(attname order by o) from unnest({$by}) with ordinality k (n, o) join pg_attribute a on a.attrelid = {$of} and a.attnum = k.n)";

foreach ($all("select conrelid::regclass::text as on_table, confrelid::regclass::text as to_table, {$named('conrelid', 'conkey')} as cols, {$named('confrelid', 'confkey')} as their
    from pg_constraint where contype = 'f' and connamespace = 'public'::regnamespace") as $k) {
    $keys[$k['on_table']][] = ['to' => $k['to_table'], 'cols' => json_decode($k['cols'], true), 'their' => json_decode($k['their'], true)];
}

foreach ($all("select conrelid::regclass::text as on_table, conname, pg_get_constraintdef(oid) as said from pg_constraint where contype = 'c' and connamespace = 'public'::regnamespace") as $c) {
    $checks[$c['on_table']][$c['conname']] = $c['said'];
}

// ── A value for a column ─────────────────────────────────────────────────────────────────────

$number = 0;

/** The plain one, tried first: different for every record, and one of the words where a check lists them. */
$plain = static function (string $table, string $name, array $c) use (&$number, $checks): string {
    $number++;

    foreach ($checks[$table] ?? [] as $said) {
        if (preg_match('/\(*"?'.preg_quote($name, '/').'"?\)?(?:::text)? = ANY \(+(?:ARRAY)?\[(.*?)\]/', $said, $list)
            && preg_match("/'([^']*)'/", $list[1], $first)) {
            return $first[1];
        }
    }

    return cut($c, match (true) {
        str_contains($c['data_type'], 'timestamp') => '2026-06-01 09:00:00',
        $c['data_type'] === 'date' => day($number),
        $c['data_type'] === 'daterange' => '['.day($number).','.day($number + 1).')',
        $c['data_type'] === 'time without time zone' => '09:00:00',
        $c['data_type'] === 'smallint' => (string) ($number % 28 + 1),
        in_array($c['data_type'], ['integer', 'bigint'], true) => (string) ($number + 100_000),
        in_array($c['data_type'], ['numeric', 'double precision', 'real'], true) => '1',
        $c['data_type'] === 'boolean' => 'false',
        in_array($c['data_type'], ['json', 'jsonb', 'ARRAY'], true) => '{}',
        $c['data_type'] === 'uuid' => sprintf('%08x-0000-4000-8000-%012x', $number, $number),
        $c['data_type'] === 'inet' => '127.0.0.1',
        str_contains($name, 'currency') => 'KWD',
        in_array($name, ['country_code', 'jurisdiction_code', 'jurisdiction'], true) => 'KW',
        preg_match('/hash|sha256|digest|fingerprint/', $name) === 1 => hash('sha256', (string) $number),
        str_contains($name, 'email') => "invented{$number}@example.test",
        default => "invented_{$number}",
    });
};

/** Any other, once a check has refused that one. The words of a check are the likeliest to please it. */
$guess = static function (string $table, string $name, array $c) use (&$number, $checks): string {
    $number++;
    $words = [];

    foreach ($checks[$table] ?? [] as $said) {
        if (str_contains($said, $name) && preg_match_all("/'([^'{}\\[\\]\\\\^\\$]{1,60})'/", $said, $quoted)) {
            array_push($words, ...$quoted[1]);
        }
    }

    $some = static fn (array $of): string => (string) $of[mt_rand(0, count($of) - 1)];

    return cut($c, match (true) {
        str_contains($c['data_type'], 'timestamp') => day(mt_rand(0, 700)).' 09:00:00',
        $c['data_type'] === 'date' => day(mt_rand(0, 700)),
        $c['data_type'] === 'daterange' => '['.day($from = mt_rand(0, 2000)).','.day($from + mt_rand(1, 300)).')',
        $c['data_type'] === 'time without time zone' => '09:00:00',
        in_array($c['data_type'], ['integer', 'bigint', 'smallint'], true) => $some([0, 1, 2, 7, 30, 360, 365, 2026]),
        in_array($c['data_type'], ['numeric', 'double precision', 'real'], true) => $some([0, 1, 0.5, 100]),
        $c['data_type'] === 'boolean' => $some(['true', 'false']),
        in_array($c['data_type'], ['json', 'jsonb'], true) => $some(['{}', '[]', '[1]', '{"a": 1}', '["a"]']),
        $c['data_type'] === 'ARRAY' => $some(['{}', '{a}']),
        $c['data_type'] === 'uuid' => sprintf('%08x-0000-4000-8000-%012x', $number, $number),
        $c['data_type'] === 'inet' => '127.0.0.1',
        $words !== [] && mt_rand(0, 9) < 8 => $some($words),
        (int) $c['longest'] === 64 => hash('sha256', (string) $number),
        (int) $c['longest'] === 3 => 'KWD',
        (int) $c['longest'] === 2 => 'KW',
        default => "invented_{$number}",
    });
};

function day(int $after): string
{
    return date('Y-m-d', strtotime('2026-01-01') + $after * 86_400);
}

function cut(array $column, string $value): string
{
    return $column['longest'] === null ? $value : substr($value, 0, (int) $column['longest']);
}

// ── A record ─────────────────────────────────────────────────────────────────────────────────

$count = static fn (string $table): int => (int) $pdo->query("select count(*) from \"{$table}\"")->fetchColumn();

/** The refusal of the database, or null where it took the record. */
$insert = static function (string $table, array $record) use ($pdo): ?string {
    $pdo->exec('savepoint one');

    try {
        $names = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", array_keys($record)));
        $pdo->prepare($record === []
            ? "insert into \"{$table}\" default values"
            : "insert into \"{$table}\" ({$names}) values (".implode(', ', array_fill(0, count($record), '?')).')')->execute(array_values($record));
        $pdo->exec('release savepoint one');

        return null;
    } catch (PDOException $refused) {
        $pdo->exec('rollback to savepoint one');

        return (string) preg_replace('/\s+/', ' ', $refused->getMessage());
    }
};

/** One record another may be tied to: the values of the columns asked for, or null where there is none. */
$one = static function (string $table, array $of) use ($all): ?array {
    $list = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $of));

    return $all("select {$list} from \"{$table}\" where ".(TIED_TO[$table] ?? 'true').' offset '.mt_rand(0, 1).' limit 1')[0]
        ?? $all("select {$list} from \"{$table}\" where ".(TIED_TO[$table] ?? 'true').' limit 1')[0] ?? null;
};

$refusals = [];

$make = static function (string $table, int $deep = 0) use (&$make, &$refusals, $columns, $keys, $checks, $plain, $guess, $insert, $one, $count): bool {
    if ($deep > 6) {
        return false;
    }

    $free = array_filter($columns[$table], static fn (array $c, string $name): bool => $c['is_identity'] !== 'YES' && $c['is_generated'] !== 'ALWAYS'
        && ! ($name === 'id' && $c['column_default'] !== null), ARRAY_FILTER_USE_BOTH);
    $must = array_filter($free, static fn (array $c): bool => $c['is_nullable'] === 'NO' && $c['column_default'] === null);
    $record = [];

    foreach ($must as $name => $c) {
        $record[$name] = $plain($table, $name, $c);
    }

    // What it has to be tied to comes first, and is made where there is none.
    foreach ($keys[$table] ?? [] as $key) {
        if (array_diff($key['cols'], array_keys($must)) !== []) {
            continue;
        }

        if ($key['to'] !== $table && $count($key['to']) === 0) {
            $make($key['to'], $deep + 1);
        }

        $found = $one($key['to'], $key['their']);

        if ($found === null) {
            $refusals[$table] = 'needs a record of '.$key['to'];

            return false;
        }

        $record = array_combine($key['cols'], array_values($found)) + $record;
    }

    $why = $insert($table, $record);

    // A check that ties columns together: the optional ones it names are given a value, one after the other.
    for ($n = 0; $why !== null && $n < 14 && preg_match('/violates check constraint "([^"]+)"/', $why, $which); $n++) {
        preg_match_all('/"?([a-z_]+)"?/', $checks[$table][$which[1]] ?? '', $words);
        $next = array_values(array_filter(array_unique($words[1]), static fn (string $w): bool => isset($free[$w]) && ! array_key_exists($w, $record)))[0] ?? null;

        if ($next === null) {
            break;
        }

        $record[$next] = $plain($table, $next, $free[$next]);
        $why = $insert($table, $record);
    }

    // Then whatever comes: every column that has to be there, some of the others, and the ties as they are.
    $tied = [];

    foreach ($keys[$table] ?? [] as $key) {
        foreach ($key['cols'] as $i => $name) {
            $tied[$name] = [$key['to'], $key['their'][$i]];
        }
    }

    for ($n = 0; $why !== null && $n < TRIES; $n++) {
        $try = [];

        foreach ($free as $name => $c) {
            if (isset($tied[$name])) {
                $value = $record[$name] ?? (isset($must[$name]) || mt_rand(0, 3) === 0 ? array_values($one($tied[$name][0], [$tied[$name][1]]) ?? [])[0] ?? null : null);

                if ($value !== null) {
                    $try[$name] = $value;
                }
            } elseif (isset($must[$name]) || mt_rand(0, 2) === 0) {
                $try[$name] = $guess($table, $name, $c);
            }
        }

        $why = $insert($table, $try);
    }

    if ($why !== null) {
        $refusals[$table] = substr($why, 0, 170);

        return false;
    }

    unset($refusals[$table]);

    return true;
};

$tables = tables($pdo);
$pdo->beginTransaction();

// Again for those that wanted a record of a table that came after them.
for ($round = 0; $round < 3; $round++) {
    foreach ($tables as $table) {
        for ($n = $count($table); $n < WANTED && ($round === 0 || $n === 0) && $make($table); $n++) {
        }
    }
}

$pdo->commit();
$empty = array_values(array_filter($tables, static fn (string $table): bool => $count($table) === 0));

printf("   %d of %d tables hold records\n", count($tables) - count($empty), count($tables));

foreach ($empty as $table) {
    printf("   none in %s: %s\n", $table, $refusals[$table] ?? 'not tried');
}
