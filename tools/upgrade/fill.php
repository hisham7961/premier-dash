<?php

declare(strict_types=1);

/**
 * Put invented records into every table that has none, so that a migration meets some.
 *
 *   php tools/upgrade/fill.php DATABASE [SEED]      another number fills it with other records
 *   COLUMNS=tasks.origin,… php tools/upgrade/fill.php DATABASE      and a record in which each of these columns says something
 *
 * A migration that runs over empty tables has shown little: what stops one is a record. These obey the
 * database and nothing else. Its types, keys and checks are read from it, a record is tried, and where the
 * database refuses it, what the refusal is about is changed and the rest stays. So they mean nothing, and
 * nobody is meant to look at them. The same database and the same number give the same records.
 *
 * A column a release adds to a table that was there is filled in no record of before. COLUMNS names those.
 *
 * It ends by naming the tables and the columns no record was found for, because those the rehearsal says nothing about.
 */
use App\Domain\Platform\EncryptedAtRest;
use Illuminate\Encryption\Encrypter;

/** Where the libraries are: beside this folder, or in the image that runs this and has them somewhere else. */
$backend = getenv('BACKEND') ?: __DIR__.'/../../backend';

require __DIR__.'/connect.php';
// Which columns are sealed is what this release says, also where the older one runs this and does not know it.
require __DIR__.'/../../backend/app/Domain/Platform/EncryptedAtRest.php';
require $backend.'/vendor/autoload.php';

/** How many records a table is given, how often one is tried, and after how many tries from the start again. */
const WANTED = 2;
const TRIES = 800;
const FROM_THE_START_AFTER = 80;

/**
 * What a record may be tied to, where the database allows more than the platform does. The question
 * whether planned cash is agreed is behind that plan and nothing else, and a file without a place of its
 * own is behind nothing. The way back takes both away.
 */
const TIED_TO = [
    'approvals' => "operation <> 'finance.planned_cash.approve'",
    // Asked of the record as it is, because the older release has the first of these places only.
    'ai_attachments' => "coalesce(to_jsonb(it) ->> 'ai_conversation_id', to_jsonb(it) ->> 'legal_entity_id', to_jsonb(it) ->> 'closing_period_id', to_jsonb(it) ->> 'legal_source_id') is not null",
];

/**
 * What nobody can invent. A seal says under the key of the server which entries the audit trail holds, so one
 * that is made up reads as a trail that somebody has touched. And what waits for an older release to be gone is
 * a record as it stood, which `premier:before-older-release` puts there.
 */
const NOT_INVENTED = ['audit_seals', 'tasks_set_aside', 'set_aside_for_an_older_release', 'set_aside_by_v7'];

mt_srand((int) ($argv[2] ?? 20261223));

$pdo = rehearsal((string) ($argv[1] ?? ''));
$all = static function (string $sql) use ($pdo): array {
    return $pdo->query($sql)->fetchAll();
};

// ── What the database asks of a record ───────────────────────────────────────────────────────

$columns = $keys = $checks = $about = [];

foreach ($all("select table_name, column_name, data_type, is_nullable, column_default, is_identity, is_generated, character_maximum_length as longest
    from information_schema.columns where table_schema = 'public' order by ordinal_position") as $c) {
    $columns[$c['table_name']][$c['column_name']] = $c;
}

$named = static fn (string $of, string $by): string => "(select json_agg(attname order by o) from unnest({$by}) with ordinality k (n, o) join pg_attribute a on a.attrelid = {$of} and a.attnum = k.n)";

foreach ($all("select conrelid::regclass::text as on_table, conname, confrelid::regclass::text as to_table, {$named('conrelid', 'conkey')} as cols, {$named('confrelid', 'confkey')} as their
    from pg_constraint where contype = 'f' and connamespace = 'public'::regnamespace") as $k) {
    $keys[$k['on_table']][$k['conname']] = ['to' => $k['to_table'], 'cols' => json_decode($k['cols'], true), 'their' => json_decode($k['their'], true)];
}

foreach ($all("select conrelid::regclass::text as on_table, conname, pg_get_constraintdef(oid) as said from pg_constraint where contype = 'c' and connamespace = 'public'::regnamespace") as $c) {
    $checks[$c['on_table']][$c['conname']] = $c['said'];
}

// The columns each check, key and index is about, by the name a refusal gives it.
foreach ($all("select conrelid::regclass::text as on_table, conname as named, {$named('conrelid', 'conkey')} as cols from pg_constraint where conkey is not null and connamespace = 'public'::regnamespace
    union all select indrelid::regclass::text, indexrelid::regclass::text, {$named('indrelid', 'indkey::int2[]')} from pg_index where indisunique and indrelid::regclass::text !~ '^pg_'") as $c) {
    $about[$c['on_table']][$c['named']] = json_decode((string) $c['cols'], true) ?: [];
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
        str_ends_with($c['data_type'], 'multirange') => $c['data_type'] === 'datemultirange' ? '{['.day($number).','.day($number + 1).')}' : "{[{$number},".($number + 1).')}',
        $c['data_type'] === 'time without time zone' => '09:00:00',
        $c['data_type'] === 'smallint' => (string) ($number % 28 + 1),
        in_array($c['data_type'], ['integer', 'bigint'], true) => (string) ($number + 100_000),
        in_array($c['data_type'], ['numeric', 'double precision', 'real'], true) => '1',
        $c['data_type'] === 'boolean' => 'false',
        in_array($c['data_type'], ['json', 'jsonb', 'ARRAY'], true) => '{}',
        $c['data_type'] === 'uuid' => sprintf('%08x-0000-4000-8000-%012x', $number, $number),
        $c['data_type'] === 'inet' => '127.0.0.1',
        // A rate is one of two currencies.
        $name === 'of_currency' => 'USD',
        // The older release never wrote another, though its database would have taken any word.
        $name === 'format' => 'csv',
        $table === 'ai_budgets' && $name === 'scope' => 'global',
        // A plan is one of a project, so one of the things has to be that.
        $table === 'fabric_entities' && $name === 'kind' => $number % 2 === 0 ? 'project' : 'product',
        str_contains($name, 'currency') => 'KWD',
        in_array($name, ['country_code', 'jurisdiction_code', 'jurisdiction'], true) => 'KW',
        preg_match('/hash|sha256|digest|fingerprint/', $name) === 1 => hash('sha256', (string) $number),
        str_contains($name, 'email') => "invented{$number}@example.test",
        // An hour of the wall.
        $name === 'at' => '09:00',
        $name === 'address' => "https://example.test/{$number}",
        $name === 'host' => "invented{$number}.example.test",
        // Words that stand in every text this invents.
        $name === 'passage' => 'invented',
        default => "invented_{$number}",
    });
};

/** Any other, once a check has refused that one. The words of a check are the likeliest to please it. */
$guess = static function (string $table, string $name, array $c) use (&$number, $checks): string {
    $number++;
    $words = [];
    $hex = false;

    foreach ($checks[$table] ?? [] as $said) {
        if (str_contains($said, $name)) {
            preg_match_all("/'([^'{}\\[\\]\\\\^\\$]{1,60})'/", $said, $quoted);
            array_push($words, ...$quoted[1]);
            $hex = $hex || str_contains($said, '{64}');
        }
    }

    $some = static fn (array $of): string => (string) $of[mt_rand(0, count($of) - 1)];

    return cut($c, match (true) {
        str_contains($c['data_type'], 'timestamp') => day(mt_rand(0, 700)).' 09:00:00',
        $c['data_type'] === 'date' => day(mt_rand(0, 700)),
        $c['data_type'] === 'daterange' => '['.day($from = mt_rand(0, 2000)).','.day($from + mt_rand(1, 300)).')',
        str_ends_with($c['data_type'], 'multirange') => '{}',
        $c['data_type'] === 'time without time zone' => '09:00:00',
        in_array($c['data_type'], ['integer', 'bigint', 'smallint'], true) => $some([0, 1, 2, 7, 30, 360, 365, 2026]),
        in_array($c['data_type'], ['numeric', 'double precision', 'real'], true) => $some([0, 1, 0.5, 100]),
        $c['data_type'] === 'boolean' => $some(['true', 'false']),
        in_array($c['data_type'], ['json', 'jsonb'], true) => $some(['{}', '[]', '[1]', '{"a": 1}', '["a"]', '["a", "b"]']),
        $c['data_type'] === 'ARRAY' => $some(['{}', '{a}']),
        $c['data_type'] === 'uuid' => sprintf('%08x-0000-4000-8000-%012x', $number, $number),
        $c['data_type'] === 'inet' => '127.0.0.1',
        ($hex || (int) $c['longest'] === 64) && ($words === [] || mt_rand(0, 1) === 0) => hash('sha256', (string) $number),
        $words !== [] && mt_rand(0, 9) < 8 => $some($words),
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

/** What the platform keeps sealed has to open with its key, or `premier:upgrade` takes the key for another installation's. */
$key = getenv('APP_KEY') ?: (preg_match('/^APP_KEY="?([^"\s]+)/m', (string) @file_get_contents($backend.'/.env'), $said) === 1 ? $said[1] : '');
$seal = new Encrypter(str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key, 'AES-256-CBC');

/** The refusal of the database, or null where it took the record. */
$insert = static function (string $table, array $record) use ($pdo, $seal): ?string {
    foreach (array_intersect_key($record, array_flip(EncryptedAtRest::COLUMNS[$table] ?? [])) as $name => $value) {
        $record[$name] = $seal->encryptString((string) $value);
    }

    $pdo->exec('savepoint one');

    try {
        $names = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", array_keys($record)));
        $pdo->prepare($record === []
            ? "insert into \"{$table}\" default values"
            : "insert into \"{$table}\" ({$names}) values (".implode(', ', array_fill(0, count($record), '?')).')')->execute(array_values($record));
        // What the database looks at only at the end is looked at now.
        $pdo->exec('set constraints all immediate');
        $pdo->exec('set constraints all deferred');
        $pdo->exec('release savepoint one');

        return null;
    } catch (PDOException $refused) {
        $pdo->exec('rollback to savepoint one');

        return (string) preg_replace('/\s+/', ' ', $refused->getMessage());
    }
};

/**
 * One record another may be tied to: the values of the columns asked for, or null where there is none. In a database in
 * use the first best is seldom of the company the record beside it is of, so one that says `$as` is taken where there is one.
 */
$one = static function (string $table, array $of, array $as = []) use ($all, $pdo): ?array {
    $list = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $of));
    $from = "select {$list} from \"{$table}\" it where ".(TIED_TO[$table] ?? 'true');
    $such = implode('', array_map(static fn (string $c, mixed $value): string => " and \"{$c}\" = ".$pdo->quote((string) $value), array_keys($as), $as));

    return $all($from.$such.' offset '.mt_rand(0, 3).' limit 1')[0] ?? $all($from.$such.' limit 1')[0] ?? ($such === '' ? null : $all($from.' limit 1')[0] ?? null);
};

/** What says once more what stands beside it: whom something is from, whose a connector is, what an improvement is about. */
$fits = static function (string $table, array $record) use ($checks): array {
    foreach ($checks[$table] ?? [] as $said) {
        preg_match_all("/\((\w+) IS NULL\) AND \(\((\w+)\)::text ~ '\^odoo:/", $said, $pairs, PREG_SET_ORDER);

        foreach ($pairs as [, $source, $origin]) {
            $record[$origin] = isset($record[$source]) ? 'source:'.$record[$source] : 'odoo:1';
        }

        if (str_contains($said, "'^own'")) {
            $record['key'] = 'own'.$record['legal_entity_id'].'_'.preg_replace('/^own\d+_/', '', (string) $record['key']);
        }
    }

    // How a cost is shared out by itself: by one measure, and nothing beside it.
    if ($table === 'enterprise_cost_rules') {
        $record = ['kind' => 'driver', 'fabric_entity_id' => null, 'tag' => null, 'value' => null, 'grows' => null, 'service' => null, 'category' => null] + $record;
    }

    return isset($record['cause_key']) ? ['cause_key' => "{$record['cause']}|{$record['about']}"] + $record : $record;
};

$refusals = $vain = [];

/** One that others need, of the kind or the company they need it of. What was refused once is not tried again for each of them. */
$such = static function (string $table, int $deep, array $as) use (&$make, &$vain): bool {
    $which = $table.json_encode($as);

    if ($deep > 2 || isset($vain[$which])) {
        return false;
    }

    // While it is tried nobody below may ask for the same.
    $vain[$which] = true;

    if ($make($table, $deep, [], $as)) {
        unset($vain[$which]);

        return true;
    }

    return false;
};

/**
 * @param  list<string>  $also  columns that have to say something, beside those the database asks for
 * @param  array<string, mixed>  $given  what it has to say, where whoever asks for it needs that: whose it is, or of which kind
 */
$make = static function (string $table, int $deep = 0, array $also = [], array $given = []) use (&$make, $such, &$refusals, $columns, $keys, $about, $plain, $guess, $fits, $insert, $one, $count): bool {
    if ($deep > 6) {
        return false;
    }

    $free = array_filter($columns[$table], static fn (array $c, string $name): bool => $c['is_identity'] !== 'YES' && $c['is_generated'] !== 'ALWAYS'
        && ! ($name === 'id' && $c['column_default'] !== null), ARRAY_FILTER_USE_BOTH);
    // What is kept sealed is filled as well, or a new key would have nothing to be tried on.
    $must = array_filter($free, static fn (array $c, string $name): bool => in_array($name, ['created_at', 'updated_at', ...(EncryptedAtRest::COLUMNS[$table] ?? []), ...$also], true) || ($c['is_nullable'] === 'NO' && $c['column_default'] === null), ARRAY_FILTER_USE_BOTH);
    $tied = [];

    foreach ($keys[$table] ?? [] as $key) {
        $tied += array_fill_keys($key['cols'], $key);

        // What it has to be tied to comes first, and is made where there is none.
        if (array_diff($key['cols'], array_keys($must)) === [] && $key['to'] !== $table && $count($key['to']) === 0) {
            $make($key['to'], $deep + 1);
        }
    }

    // What the database writes by itself where nothing is said, such as the kind of thing a record is about.
    $itself = [];

    foreach ($columns[$table] as $name => $c) {
        if (! isset($must[$name]) && preg_match("/^'([^']*)'::/", (string) $c['column_default'], $said) === 1) {
            $itself[$name] = $said[1];
        }
    }

    $start = static function () use ($such, $deep, $table, $given, $must, $itself, $keys, $plain, $one, $also): ?array {
        $record = [];
        $known = $given + $itself;

        foreach ($must as $name => $c) {
            $record[$name] = $given[$name] ?? $plain($table, $name, $c);
        }

        foreach ($keys[$table] ?? [] as $key) {
            if (array_diff($key['cols'], array_keys($must), array_keys($itself)) !== []) {
                continue;
            }

            $as = array_filter(array_combine($key['their'], array_map(static fn (string $c): mixed => $known[$c] ?? null, $key['cols'])), static fn (mixed $value): bool => $value !== null);

            $found = $one($key['to'], $key['their'], $as);

            // None of that kind, or of that company: one is made.
            if ($as !== [] && $found !== null && array_diff_assoc($as, $found) !== [] && $key['to'] !== $table && $such($key['to'], $deep + 1, $as)) {
                $found = $one($key['to'], $key['their'], $as);
            }

            if ($found === null) {
                return null;
            }

            $known = array_combine($key['cols'], array_values($found)) + $known;
            $record = array_combine($key['cols'], array_values($found)) + $record;
        }

        // Whatever names a part of an office is a limit of the workforce center, and of nothing else.
        return in_array('workforce_office_id', $also, true) && isset($record['scope']) ? ['scope' => 'workforce'] + $record : $record;
    };

    $record = [];
    $why = null;

    for ($n = 0; $n < TRIES; $n++) {
        if ($n % FROM_THE_START_AFTER === 0 && ($record = $start()) === null) {
            $refusals[$table] = 'needs a record of another table that has none';

            return false;
        }

        if (($why = $insert($table, $record = $fits($table, $record))) === null) {
            unset($refusals[$table]);

            return true;
        }

        // What the refusal is about: the columns of the check, the key or the index it names, or the one column.
        $named = preg_match('/constraint "([^"]+)"/', $why, $which) === 1 ? $which[1] : '';
        $these = array_values(array_intersect(
            preg_match('/null value in column "([^"]+)"/', $why, $empty) === 1 ? [$empty[1]] : ($about[$table][$named] ?? []),
            array_keys($free),
        ));

        // A rule that is a function names nothing, so any column may be meant.
        if ($these === []) {
            $these = array_keys($free);
        }

        for ($change = mt_rand(1, 2); $change > 0; $change--) {
            $name = $these[mt_rand(0, count($these) - 1)];

            if (! isset($must[$name]) && array_key_exists($name, $record) && mt_rand(0, 2) === 0) {
                unset($record[$name]);
            } elseif (isset($tied[$name])) {
                $key = $tied[$name];
                // What another key of this record says as well, such as whose it is.
                $as = [];

                foreach ($key['cols'] as $at => $its) {
                    if ($its !== $name && isset($record[$its]) && array_any($keys[$table], static fn (array $other): bool => $other !== $key && in_array($its, $other['cols'], true))) {
                        $as[$key['their'][$at]] = $record[$its];
                    }
                }

                // Another one, or half the time another that agrees with that, which is made where there is none.
                if ($as !== [] && mt_rand(0, 1) === 0) {
                    $found = $one($key['to'], $key['their'], $as);

                    // Now and then one more, for a record that is about two of them.
                    if ($found !== null && (array_diff_assoc($as, $found) !== [] || ($n > 40 && mt_rand(0, 19) === 0)) && $such($key['to'], $deep + 1, $as)) {
                        $found = $one($key['to'], $key['their'], $as);
                    }
                } else {
                    $found = $one($key['to'], $key['their']);
                }

                $record = $found === null ? $record : array_combine($tied[$name]['cols'], array_values($found)) + $record;
            } else {
                $record[$name] = mt_rand(0, 3) === 0 ? $plain($table, $name, $free[$name]) : $guess($table, $name, $free[$name]);
            }
        }
    }

    $refusals[$table] = substr((string) $why, 0, 170);

    return false;
};

$tables = array_values(array_diff(tables($pdo), NOT_INVENTED));

// Again for those that wanted a record of a table that came after them. One transaction a table: a database
// with the settings it is delivered with has not room for the locks of all of them together.
for ($round = 0; $round < 3; $round++) {
    foreach ($tables as $table) {
        $pdo->beginTransaction();
        $pdo->exec('set constraints all deferred');

        for ($n = $count($table); $n < WANTED && ($round === 0 || $n === 0) && $make($table); $n++) {
        }

        $pdo->commit();
    }
}

$unsaid = [];

foreach (array_filter(explode(',', (string) getenv('COLUMNS'))) as $place) {
    [$table, $column] = explode('.', $place);
    $says = static fn (): bool => (bool) $pdo->query("select exists (select 1 from \"{$table}\" where \"{$column}\" is not null)")->fetchColumn();

    if ($says()) {
        continue;
    }

    // A key of two columns says something only with both, and a scenario of the business has all of it or none.
    $with = match ($table) {
        'ai_budgets' => ['workforce_office_id', 'workforce_budget_id', $column],
        'what_if_scenarios' => ['model', 'model_version', 'companies', 'currency', 'needs', 'starts_on', 'ends_on', 'ground_from', 'ground_to', 'ground', 'assumed', 'result', 'digest', 'came', 'came_at', $column],
        default => [$column],
    };

    foreach ($keys[$table] ?? [] as $key) {
        in_array($column, $key['cols'], true) && array_push($with, ...$key['cols']);
    }

    $pdo->beginTransaction();
    $pdo->exec('set constraints all deferred');
    $make($table, 0, array_values(array_unique($with)));
    $pdo->commit();
    $says() || $unsaid[] = $place.': '.($refusals[$table] ?? 'the record left it out');
}

$empty = array_values(array_filter($tables, static fn (string $table): bool => $count($table) === 0));

printf("   %d of %d tables hold records\n", count($tables) - count($empty), count($tables));

foreach ($empty as $table) {
    printf("   none in %s: %s\n", $table, $refusals[$table] ?? 'not tried');
}

foreach ($unsaid as $place) {
    printf("   nothing in %s\n", $place);
}
