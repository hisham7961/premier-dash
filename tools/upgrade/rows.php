<?php

declare(strict_types=1);

/**
 * Whether every record that was there is still there, unchanged.
 *
 *   php tools/upgrade/rows.php DATABASE FILE      the first time writes down what each table holds
 *                                                 every later time compares with that
 *
 * A record is what stands in the columns its table had when the file was written, so a column an upgrade
 * adds changes nothing. New records are counted and are no fault: an upgrade writes some. A record that is
 * gone or says something else is one, and then this ends with 1 and names the columns. What an upgrade
 * changes on purpose is listed below and said, and is no fault.
 */
require __DIR__.'/connect.php';

/** What working out a duty again may rewrite in it. Nobody's own words are among them. */
const WORKED_OUT = ['applicability', 'applicability_reason', 'compliance_status', 'determined_rule_version_id', 'determined_at',
    'due_on', 'due_timezone', 'due_basis', 'due_rule_version_id', 'updated_at'];

/** What the upgrade rewrites in a record that was there before, by its table: the columns, and what it is. */
const ON_PURPOSE = [
    'permissions' => [['description', 'updated_at'], 'whose description says anew what "View tax" opens'],
    'legal_obligations' => [WORKED_OUT, 'worked out again with the rules in force'],
    'legal_obligation_contributions' => [['legal_rule_version_id', ...WORKED_OUT], 'worked out again with the rules in force'],
];

[, $database, $file] = $argv + [1 => '', 2 => ''];
$pdo = rehearsal($database);
$pdo->exec("set timezone to 'UTC'");
$before = is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : null;
$columns = $before['columns'] ?? [];

if ($before === null) {
    foreach ($pdo->query("select table_name, column_name from information_schema.columns where table_schema = 'public' order by 1, ordinal_position") as $c) {
        $columns[$c['table_name']][] = $c['column_name'];
    }

    $columns = array_intersect_key($columns, array_flip(tables($pdo)));
}

/** One number for each column over the records up to a number of the table, to say which one changed. */
$sums = static function (string $table, array $of, ?int $upTo) use ($pdo): array {
    $list = implode(', ', array_map(static fn (string $c): string => "sum(hashtextextended(coalesce(\"{$c}\"::text, '~'), 0)::numeric)::text as \"{$c}\"", $of));

    return $pdo->query("select {$list} from \"{$table}\"".($upTo === null ? '' : " where id <= {$upTo}"))->fetch() ?: [];
};

$now = [];

foreach ($columns as $table => $of) {
    $list = implode(', ', array_map(static fn (string $column): string => "\"{$column}\"", $of));

    try {
        $now[$table] = array_count_values($pdo->query("select md5(row({$list})::text) from \"{$table}\"")->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException) {
        // The table or one of its columns is gone.
        $now[$table] = [];
    }
}

$held = array_sum(array_map(array_sum(...), $now));

if ($before === null) {
    $last = $each = [];

    foreach ($columns as $table => $of) {
        $numbered = in_array('id', $of, true) && is_int($pdo->query("select max(id) as id from \"{$table}\"")->fetch()['id']);
        $last[$table] = $numbered ? $pdo->query("select max(id) as id from \"{$table}\"")->fetch()['id'] : null;
        $each[$table] = $sums($table, $of, $last[$table]);
    }

    file_put_contents($file, json_encode(['columns' => $columns, 'rows' => $now, 'last' => $last, 'sums' => $each], JSON_THROW_ON_ERROR));
    printf("   %d tables with %s records written down\n", count($now), number_format($held));
    exit(0);
}

$lost = $new = [];

foreach ($before['rows'] as $table => $rows) {
    foreach ($rows as $row => $times) {
        $lost[$table] = ($lost[$table] ?? 0) + max(0, $times - ($now[$table][$row] ?? 0));
    }

    $new[$table] = array_sum($now[$table]) - array_sum($rows) + ($lost[$table] ?? 0);
}

$lost = array_filter($lost);
$said = [];

foreach ($lost as $table => $count) {
    $changed = $now[$table] === [] ? [] : array_keys(array_diff_assoc($sums($table, $columns[$table], $before['last'][$table]), $before['sums'][$table]));

    if (isset(ON_PURPOSE[$table]) && $changed !== [] && array_diff($changed, ON_PURPOSE[$table][0]) === []) {
        printf("   changed on purpose: %d in %s, %s. Apart from that\n", $count, $table, ON_PURPOSE[$table][1]);
        $new[$table] -= $count;
        unset($lost[$table]);
    } else {
        $gone = $changed === [] || in_array('id', $changed, true);
        $said[] = "{$table} {$count} (".($gone ? 'records are gone' : implode(', ', $changed)).')';
        // One that says something else was counted among the new ones as well.
        $new[$table] -= $gone ? 0 : min($count, $new[$table]);
    }
}

$new = array_filter($new);

printf("   %s of the records from before are there as they were\n", $lost === [] ? 'all' : 'NOT all');

if ($new !== []) {
    echo '   added since: ', implode(', ', array_map(static fn (string $t, int $n): string => "{$t} {$n}", array_keys($new), $new)), "\n";
}

if ($lost !== []) {
    echo '   gone or changed: ', implode(', ', $said), "\n";
    exit(1);
}
