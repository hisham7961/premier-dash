#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What people looking at the business pages notice while every company's duties are worked out.
 *
 * The same cases of `api.php` are asked three times: alone, beside the evaluation, and alone again. The
 * evaluation is the one the night runs, `premier:evaluate-obligations`: a job for each company on the
 * queue `legal`, taken by as many workers as production gives that queue and at the same low priority.
 * When it ends before the pages have been asked, it is begun again.
 *
 *   php tools/bench/beside-evaluation.php --database=premier_bench
 *   php tools/bench/beside-evaluation.php --database=premier_bench --cases=all --runs=15 --json=beside.json
 *
 * A page counts as slowed where its slowest request beside the evaluation took over `--slower` percent
 * and over 50 ms more than the slower of its two passes alone, or where it met its target alone and no
 * longer does. The two passes alone say what the machine does by itself. A case in which they differ by
 * as much is marked: the machine was busy with something else, and that line compares nothing.
 *
 * It ends with 2 where nothing was evaluated while the pages were asked, and with 1 where a page was
 * slowed, a case failed or an evaluation did. The queue and the cache are names of its own in the Redis
 * it is given, which it takes away again. Nothing else in there is touched, and no other queue is worked.
 */

use App\Jobs\EvaluateLegalObligations;
use App\Models\LegalMonitoringRun;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

/** One of each kind of page people have open all day, the widest questions among them. */
const USUAL = 'dashboard (year),sales (year),finance (year),query: revenue by month,query: product × month,report: invoices,report: financial summary,'
    .'customers (page 1),global search: "marina",orders (page 100),invoices (overdue),ledger: entry lines,cash flow (30 days),scope: every company';

$options = ['database' => 'premier_bench', 'runs' => 3, 'cases' => USUAL, 'slower' => 25, 'workers' => 0, 'json' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

if (! preg_match('/bench|perf/', $options['database'])) {
    fwrite(STDERR, "An evaluation writes what it finds. {$options['database']} is not named as a database for measuring.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');

$given = (array) config('horizon.environments.production.supervisor-legal') + (array) config('horizon.defaults.supervisor-legal');
$workers = $options['workers'] ?: (int) $given['maxProcesses'];

// ── Its own names in Redis, and its own folder ───────────────────────────────────────────────

$own = 'premier_beside_'.bin2hex(random_bytes(4)).':';
$folder = sys_get_temp_dir().'/'.rtrim($own, ':');
mkdir($folder, 0700);
config(['database.redis.options.prefix' => $own]);
// Whatever was opened before that still has the name of the installation.
$app->forgetInstance('redis');
Redis::clearResolvedInstance('redis');

// All it starts works on this database, whatever configuration somebody cached, and tells nobody anything:
// a copy of a business has its people and their telephones in it.
$around = [
    'DB_DATABASE' => $options['database'], 'APP_CONFIG_CACHE' => $folder.'/no-config.php',
    'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis', 'REDIS_PREFIX' => $own, 'CACHE_PREFIX' => 'cache:',
    'MAIL_MAILER' => 'array', 'FCM_ENABLED' => 'false',
    'HTTPS_PROXY' => 'http://127.0.0.1:9', 'HTTP_PROXY' => 'http://127.0.0.1:9', 'NO_PROXY' => '',
];
$run = static fn (array $command): Process => new Process($command, $backend, $around, timeout: null);
$artisan = static fn (string ...$said): array => [PHP_BINARY, 'artisan', ...$said];

/** @var list<Process> $started */
$started = [];

register_shutdown_function(static function () use (&$started, $folder): void {
    foreach ($started as $process) {
        $process->stop(5);
    }

    foreach (['default', 'cache'] as $connection) {
        foreach (Redis::connection($connection)->keys('*') as $key) {
            Redis::connection($connection)->del(preg_replace('/^premier_beside_[0-9a-f]+:/', '', (string) $key));
        }
    }

    File::deleteDirectory($folder);
});

// ── Asked once: over which companies, and what a pass gives back ─────────────────────────────

$listed = $run($artisan('premier:evaluate-obligations', '--dry-run'))->mustRun()->getOutput();
$companies = preg_match_all('/^\d+  /m', $listed);

if ($companies === 0) {
    fwrite(STDERR, "No company in {$options['database']} has its duties worked out, so there is nothing to measure beside. Load `legal-records.php` first.\n");
    exit(2);
}

$pages = static function (string $as) use ($run, $options, $folder): Process {
    $filter = $options['cases'] === 'all' ? [] : ['--filter='.$options['cases']];

    return $run([PHP_BINARY, __DIR__.'/api.php', '--part=business', '--database='.$options['database'], '--runs='.$options['runs'], "--json={$folder}/{$as}.json", ...$filter]);
};

$told = static function (Process $asked, string $as) use ($folder): array {
    if (! is_file("{$folder}/{$as}.json")) {
        fwrite(STDERR, $asked->getOutput().$asked->getErrorOutput());
        exit(1);
    }

    return json_decode((string) file_get_contents("{$folder}/{$as}.json"), true, flags: JSON_THROW_ON_ERROR);
};

$alone = static function (string $as) use ($pages, $told, &$started): array {
    $started[] = $asked = $pages($as);
    $asked->run();

    return $told($asked, $as);
};

// ── The three passes ─────────────────────────────────────────────────────────────────────────

printf("%s: %d companies to work out, %d workers on the queue legal, %d requests a case.\n", $options['database'], $companies, $workers, max(3, $options['runs']));

$before = $alone('before');
echo "Asked alone.\n";

$since = DB::selectOne('select now() as now')->now;
$rounds = [];
$atWork = [];
$looked = $busy = 0;

$begin = static function () use ($run, $artisan, $workers, $given, &$rounds, &$atWork, &$started): void {
    $run($artisan('premier:evaluate-obligations', '--again'))->mustRun();
    $atWork = [];

    for ($n = 0; $n < $workers; $n++) {
        $worker = $run(['nice', '-n', (string) $given['nice'], ...$artisan('queue:work', 'redis', '--queue=legal', '--stop-when-empty', '--tries=1', '--timeout='.$given['timeout'], '--memory='.$given['memory'])]);
        $worker->start();
        $started[] = $atWork[] = $worker;
    }

    $rounds[] = $atWork;
};

$begin();
$started[] = $asked = $pages('beside');
$asked->start();

while ($asked->isRunning()) {
    $looked++;

    if (array_filter($atWork, static fn (Process $worker): bool => $worker->isRunning()) !== []) {
        $busy++;
    } else {
        $begin();
    }

    usleep(50_000);
}

$beside = $told($asked, 'beside');

// The last one is let to its end: half an evaluation proves nothing about whether they all come through.
foreach ($atWork as $worker) {
    $worker->wait();
}

echo "Asked beside the evaluation.\n";
$after = $alone('after');
echo "Asked alone again.\n\n";

// ── What was worked out ──────────────────────────────────────────────────────────────────────

$work = '';

foreach (array_merge(...$rounds) as $worker) {
    $work .= $worker->getOutput().$worker->getErrorOutput();
}

$name = preg_quote(EvaluateLegalObligations::class, '/');
$done = preg_match_all("/{$name}.*\\bDONE\\b/", $work);
$broke = preg_match_all("/{$name}.*\\bFAIL/", $work);
$stands = LegalMonitoringRun::query()->withoutGlobalScopes()->where('subject', LegalMonitoringRun::RE_EVALUATION)->where('started_at', '>=', $since)->pluck('state')->countBy();
$share = $looked === 0 ? 0 : (int) round(100 * $busy / $looked);

printf("%d evaluations came to their end in %d rounds over %d companies, %d broke. Workers were at it for %d%% of the time the pages were asked.\n\n",
    $done, count($rounds), $companies, $broke, $share);

// ── Side by side ─────────────────────────────────────────────────────────────────────────────

printf("%-34s %9s %9s %9s %9s %8s\n", 'case', 'p50 alone', 'beside', 'p95 alone', 'beside', 'target');
echo str_repeat('─', 96), "\n";

$slowed = [];
$unsteady = 0;
$rows = [];
$apart = static fn (float $more, float $less): bool => $more > $less * (1 + $options['slower'] / 100) && $more > $less + 50;

foreach ($beside['results'] as $label => $met) {
    if (! isset($before['results'][$label], $after['results'][$label])) {
        continue;
    }

    [$p50, $p95] = [max($before['results'][$label]['p50'], $after['results'][$label]['p50']), max($before['results'][$label]['p95'], $after['results'][$label]['p95'])];
    $why = match (true) {
        $p95 <= $met['target'] && $met['p95'] > $met['target'] => 'over its target only beside the evaluation',
        $apart($met['p95'], $p95) => sprintf('%d%% slower', (int) round(100 * ($met['p95'] / $p95 - 1))),
        default => null,
    };
    $slowed += $why === null ? [] : [$label => $why];
    $moved = $apart($p95, min($before['results'][$label]['p95'], $after['results'][$label]['p95']));
    $unsteady += $moved ? 1 : 0;
    $rows[$label] = [
        'p50_alone' => [$before['results'][$label]['p50'], $after['results'][$label]['p50']], 'p50_beside' => $met['p50'],
        'p95_alone' => [$before['results'][$label]['p95'], $after['results'][$label]['p95']], 'p95_beside' => $met['p95'],
        'target' => $met['target'], 'slowed' => $why, 'unsteady' => $moved,
    ];
    printf("%-34s %9.1f %9.1f %9.1f %9.1f %8d  %s\n", mb_substr((string) $label, 0, 34), $p50, $met['p50'], $p95, $met['p95'], $met['target'], $why ?? ($moved ? 'its two passes alone differ' : ''));
}

echo str_repeat('─', 96), "\n";
printf("%d cases, %d slowed, %d in which the two passes alone differ too much to compare with.\n", count($rows), count($slowed), $unsteady);

foreach (['failed' => $beside['failed'] + $before['failed'] + $after['failed'], 'empty' => $beside['empty']] as $what => $which) {
    foreach ($which as $label => $said) {
        printf("  %s: %s\n", $what, is_int($label) ? json_encode($said) : $label);
    }
}

if ($options['json'] !== '') {
    file_put_contents($options['json'], json_encode([
        ...array_intersect_key($beside, array_flip(['commit', 'changed_since', 'measured_on', 'machine', 'holds', 'database', 'runs', 'php'])),
        'evaluation' => ['companies' => $companies, 'workers' => $workers, 'rounds' => count($rounds), 'finished' => $done, 'broke' => $broke, 'share_of_the_time' => $share, 'on_record' => $stands],
        'slower' => $options['slower'],
        'results' => $rows,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    printf("Written to %s\n", $options['json']);
}

exit(match (true) {
    $beside['failed'] !== [] || $broke > 0 || ($stands['failed'] ?? 0) > 0 || $slowed !== [] => 1,
    $done === 0 || ($stands['finished'] ?? 0) === 0 || $rows === [] => 2,
    default => 0,
});
