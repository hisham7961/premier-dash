<?php

declare(strict_types=1);

/**
 * Whether every record that was there is still there, unchanged.
 *
 *   php tools/upgrade/rows.php DATABASE FILE           the first time writes down what each table holds
 *                                                      every later time compares with that
 *   php tools/upgrade/rows.php DATABASE FILE --in-use  the same, where people and guardians worked with it since
 *
 * A record is what stands in the columns its table had when the file was written, so a column an upgrade
 * adds changes nothing. New records are counted and are no fault: an upgrade writes some. A record that is
 * gone or says something else is one, and then this ends with 1 and names the columns. What an upgrade
 * changes on purpose is listed below and said, and is no fault.
 *
 * What each record said is kept in the database itself, in a schema of its own beside the platform's, so a
 * business with millions of them takes no more memory than one with a hundred.
 */
require __DIR__.'/connect.php';

/** What working out a duty again may rewrite in it. Nobody's own words are among them. */
const WORKED_OUT = ['applicability', 'applicability_reason', 'compliance_status', 'determined_rule_version_id', 'determined_at',
    'due_on', 'due_timezone', 'due_basis', 'due_rule_version_id', 'computed_status', 'status_because', 'status_since', 'updated_at'];

/** What the upgrade rewrites in a record that was there before, by its table: the columns, and what it is. */
const ON_PURPOSE = [
    'permissions' => [['description', 'updated_at'], 'whose description says anew what "View tax" opens'],
    'legal_obligations' => [WORKED_OUT, 'worked out again with the rules in force'],
    'legal_obligation_contributions' => [['legal_rule_version_id', 'inputs_sealed', ...WORKED_OUT], 'worked out again with the rules in force'],
    // Every night does both, and the first evaluation after an upgrade is such a night.
    'legal_obligation_exceptions' => [['ended_on', 'ended_because', 'updated_at'], 'which ended, because the rule behind it is in force no longer'],
    'cross_border_determinations' => [['superseded_by_id', 'updated_at'], 'which a newer one follows, worked out with the rules in force'],
    'odoo_capabilities' => [['probed_at'], 'which Odoo is asked for again at the next synchronisation'],
    // Not the upgrade: a rehearsal that signs in between two steps to see whether somebody is still known.
    'personal_access_tokens' => [['last_used_at', 'updated_at'], 'used since then'],
    // Nor this: the older release runs between two steps, and counts an error it meets once more.
    'platform_error_groups' => [['occurrences', 'last_seen_at', 'updated_at'], 'met once more by the release that ran in between'],
    'sync_checkpoints' => [['cursor_write_date', 'backfill_complete', 'full_import_completed_at', 'full_import_provider', 'full_import_mode',
        'consecutive_failures', 'last_failure_kind', 'last_error_code'], 'read again from the beginning, because more is kept of each'],
    // Where the release of Odoo does not say it. The older release wrote nought.
    'inventory_movements' => [['quantity'], 'whose quantity this Odoo does not say'],
    'purchase_order_items' => [['discount'], 'whose discount this Odoo does not say'],
    'payments' => [['state'], 'called off, in the one word for it'],
    // Not the upgrade either: the way back to a release that knows no AI employee.
    'tasks' => [['assigned_to', 'assigned_by', 'assigned_at', 'assigned_deployment_id', 'updated_at'], 'which an AI employee had, and the person who answers for it has since an older release ran'],
];

/** What use rewrites besides, in a rehearsal that lets the invented business go through it. None of it may be gone. */
const IN_USE = [
    'strategy_guardians' => [['heard', 'heard_since', 'heard_last', 'updated_at'], 'which listened to the world outside'],
    'strategy_incidents' => [['seen_times', 'last_seen_at', 'last_changed_at', 'updated_at'], 'which a guardian saw once more'],
    'research_hosts' => [['updated_at'], 'which were asked again'],
    'sales_orders' => [['client_order_ref'], 'which carry the number of a store, as the invented business has it'],
    'sync_checkpoints' => [['last_success_at', 'last_attempt_at'], 'because the invented Odoo was read again'],
];

[, $database, $file, $since] = $argv + [1 => '', 2 => '', 3 => ''];
$onPurpose = [...ON_PURPOSE, ...($since === '--in-use' ? IN_USE : [])];
$pdo = rehearsal($database);
$pdo->exec("set timezone to 'UTC'");
$before = is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : null;
$columns = $before['columns'] ?? [];
// Two files are two moments, and each has its own.
$kept = 'as_it_was_'.preg_replace('/\W+/', '_', basename($file, '.json'));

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

/** What each record of a table says, as one number for all of it, and how often the same is said. */
$said = static fn (string $table, array $of): string => sprintf(
    'select md5(row(%s)::text) as said, count(*) as times from "%s" group by 1',
    implode(', ', array_map(static fn (string $column): string => "\"{$column}\"", $of)),
    $table,
);

if ($before === null) {
    $last = $each = [];
    $held = 0;
    $pdo->exec("set client_min_messages to warning; drop schema if exists {$kept} cascade; create schema {$kept}");

    foreach ($columns as $table => $of) {
        $numbered = in_array('id', $of, true) && is_int($pdo->query("select max(id) as id from \"{$table}\"")->fetch()['id']);
        $last[$table] = $numbered ? $pdo->query("select max(id) as id from \"{$table}\"")->fetch()['id'] : null;
        $each[$table] = $sums($table, $of, $last[$table]);
        $pdo->exec("create table {$kept}.\"{$table}\" as {$said($table, $of)}");
        $held += (int) $pdo->query("select coalesce(sum(times), 0) as held from {$kept}.\"{$table}\"")->fetch()['held'];
    }

    file_put_contents($file, json_encode(['columns' => $columns, 'last' => $last, 'sums' => $each], JSON_THROW_ON_ERROR));
    printf("   %d tables with %s records written down\n", count($columns), number_format($held));
    exit(0);
}

$lost = $new = $away = [];

foreach ($columns as $table => $of) {
    try {
        $apart = $pdo->query("select coalesce(sum(greatest(coalesce(was.times, 0) - coalesce(now.times, 0), 0)), 0)::bigint as lost,
                coalesce(sum(greatest(coalesce(now.times, 0) - coalesce(was.times, 0), 0)), 0)::bigint as added
            from {$kept}.\"{$table}\" was full join ({$said($table, $of)}) now using (said)")->fetch();
        [$lost[$table], $new[$table]] = [(int) $apart['lost'], (int) $apart['added']];
    } catch (PDOException) {
        // The table or one of its columns is gone, and with it whatever stood there.
        $away[$table] = true;
        [$lost[$table], $new[$table]] = [(int) $pdo->query("select coalesce(sum(times), 0) as held from {$kept}.\"{$table}\"")->fetch()['held'], 0];
    }
}

$lost = array_filter($lost);
$faults = [];

foreach ($lost as $table => $count) {
    $changed = isset($away[$table]) ? [] : array_keys(array_diff_assoc($sums($table, $columns[$table], $before['last'][$table]), $before['sums'][$table]));

    if (isset($onPurpose[$table]) && $changed !== [] && array_diff($changed, $onPurpose[$table][0]) === []) {
        printf("   changed on purpose: %d in %s, %s. Apart from that\n", $count, $table, $onPurpose[$table][1]);
        $new[$table] -= $count;
        unset($lost[$table]);
    } else {
        $gone = $changed === [] || in_array('id', $changed, true);
        $faults[] = "{$table} {$count} (".($gone ? 'records are gone' : implode(', ', $changed)).')';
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
    echo '   gone or changed: ', implode(', ', $faults), "\n";
    exit(1);
}
