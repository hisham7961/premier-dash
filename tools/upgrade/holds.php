<?php

declare(strict_types=1);

/**
 * Bring a scratch database to this release and say how long each migration held which of the tables that were there.
 *
 *   php tools/upgrade/holds.php DATABASE [LEAST]      those that took LEAST milliseconds or held a table so long, 100 where nothing is said
 *
 * The database is at an older release and may be large: restore a backup under another name with the word "rehearsal" in it.
 * A migration is one transaction, so what it has once taken it keeps until its end. From the first statement after which
 * the database lists the lock until the transaction is over is told here, and whether nobody could read meanwhile or
 * nobody could write. `rehearse.sh` says whether the way is right; this one says what it costs people who are at work.
 */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** The locks that keep others out, and whom. */
const KEEPS_OUT = ['AccessExclusiveLock' => 'nobody reads', 'ExclusiveLock' => 'nobody writes', 'ShareRowExclusiveLock' => 'nobody writes', 'ShareLock' => 'nobody writes'];

[, $database, $least] = $argv + [1 => '', 2 => '100'];

if (! str_contains($database, 'rehearsal')) {
    fwrite(STDERR, "{$database} is not named as a rehearsal.\n");
    exit(1);
}

$backend = getenv('BACKEND') ?: __DIR__.'/../../backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();
config(['database.connections.pgsql.database' => $database, 'logging.default' => 'null']);
DB::purge('pgsql');

$there = array_flip(DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename')->all());
$modes = "'".implode("', '", array_keys(KEEPS_OUT))."'";
$name = $began = null;
$held = $took = [];
$isLooking = false;

$look = static function () use (&$held, &$isLooking, &$name, $there, $modes): void {
    if ($name === null || $isLooking) {
        return;
    }

    $isLooking = true;

    foreach (DB::select("select c.relname as on_table, l.mode from pg_locks l join pg_class c on c.oid = l.relation where l.pid = pg_backend_pid() and l.granted and c.relkind = 'r' and l.mode in ({$modes})") as $one) {
        if (isset($there[$one->on_table])) {
            $held[$name][$one->on_table][KEEPS_OUT[$one->mode]] ??= hrtime(true);
        }
    }

    $isLooking = false;
};

Event::listen(static function (MigrationStarted $event) use (&$name, &$began): void {
    $name = basename((string) (new ReflectionClass($event->migration))->getFileName(), '.php');
    $began = hrtime(true);
});
DB::listen($look);
Event::listen(static function (MigrationEnded $event) use ($look): void {
    $look();
});

$over = static function () use (&$name, &$began, &$held, &$took): void {
    if ($name === null || DB::transactionLevel() > 0) {
        return;
    }

    $now = hrtime(true);
    $took[$name] = ($now - $began) / 1e6;
    $held[$name] = array_map(static fn (array $how): array => array_map(static fn (int $since): float => ($now - $since) / 1e6, $how), $held[$name] ?? []);
    $name = null;
};
Event::listen(static fn (TransactionCommitted $event) => $over());

$code = Artisan::call('migrate', ['--force' => true]);
$over();

if ($code !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}

printf("   %d migrations in %.1f seconds, over %s\n", count($took), array_sum($took) / 1000, DB::selectOne('select pg_size_pretty(pg_database_size(current_database())) as size')->size);

foreach ($took as $one => $ms) {
    $longest = max([0, ...array_map(max(...), $held[$one])]);

    if (max($ms, $longest) < (float) $least) {
        continue;
    }

    printf("   %6.0f ms  %s\n", $ms, $one);

    foreach ($held[$one] as $table => $how) {
        foreach ($how as $whom => $for) {
            printf("              %6.0f ms %s %s\n", $for, $whom, $table);
        }
    }
}

$all = [];

foreach ($held as $tables) {
    foreach ($tables as $table => $how) {
        foreach ($how as $whom => $for) {
            $all[$whom][$table] = max($all[$whom][$table] ?? 0, $for);
        }
    }
}

foreach ($all as $whom => $tables) {
    arsort($tables);
    printf("   %s, at most at once: %s\n", $whom, implode(', ', array_map(static fn (string $table, float $for): string => sprintf('%s %.0f ms', $table, $for), array_keys($tables), $tables)));
}
