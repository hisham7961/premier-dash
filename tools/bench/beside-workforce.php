#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What a reader waits for while AI employees work, and how quickly the employees get on.
 *
 * The same questions are asked three times: alone, beside the lane `workforce` at full, and alone again. The lane is
 * the worker of the platform itself (`queue:work`), as many as production gives it, at the same low priority and with
 * the same memory, over a Redis of its own on this machine; `workforce-lane.php` gives it work and says what that is.
 * More always waits than there are workers, and nobody rests between two pieces.
 *
 *   php tools/bench/beside-workforce.php --database=bench_workforce --folder=storage/bench/workforce
 *   php tools/bench/beside-workforce.php --database=bench_workforce --folder=storage/bench/workforce --what=queue --seconds=30
 *
 * `--what` is `business`, `legal`, `center` (the pages of the strategic center), `workforce` (those of this center, out
 * of `workforce-pages.php`) and `queue`, or some of them. `queue` asks no page. It tells how many pieces are done in a
 * minute, how long one waits and how long it takes, with one worker and with all; the same with prepared answers of a
 * model that take `--pause` seconds; an office with three pieces beside one with three hundred; how long until an
 * event reaches somebody who looks; how long a stop takes. Each lasts `--seconds`.
 *
 * What it met stands in the folder, a file for each part. A part whose file is there is not measured again; without
 * asking anything the table, `<part>.md`, is written anew from it. `workforce-tables.py` puts the tables into a document.
 *
 * It ends with 2 where the lane finished nothing while the pages were asked, and with 1 where something did not answer.
 * A page over its budget is told by name and changes nothing about that.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$options = ['database' => '', 'folder' => '', 'what' => 'business,legal,center,workforce,queue', 'runs' => 3, 'seconds' => 120, 'pause' => 4, 'filter' => '', 'page' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

if (! preg_match('/bench/i', $options['database']) || $options['folder'] === '') {
    fwrite(STDERR, "--database and --folder have to be named, and the database has to say that it is one for measuring: work is given in it.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');

$given = (array) config('horizon.environments.production.supervisor-workforce') + (array) config('horizon.defaults.supervisor-workforce');
$workers = (int) $given['maxProcesses'];
$folder = str_starts_with($options['folder'], '/') ? $options['folder'] : getcwd().'/'.$options['folder'];
is_dir($folder) || mkdir($folder, 0755, true);
$own = sys_get_temp_dir().'/lane-'.bin2hex(random_bytes(4));
$parts = explode(',', $options['what']);

// ── What is started, and ends with this ──────────────────────────────────────────────

/** @var list<Process> $started */
$started = [];
register_shutdown_function(static function () use (&$started, $own): void {
    foreach (array_reverse($started) as $process) {
        $process->stop(20);
    }

    array_map(unlink(...), array_filter(glob($own.'/*') ?: [], is_file(...)));
    is_dir($own) && rmdir($own);
});
pcntl_async_signals(true);
array_map(static fn (int $signal): bool => pcntl_signal($signal, static fn () => exit(1)), [SIGINT, SIGTERM, SIGHUP]);

$port = static function (): int {
    $door = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($door, false);
    fclose($door);

    return (int) substr($name, strrpos($name, ':') + 1);
};
[$redis, $gateway] = [$port(), $port()];

// Everything beside this process has it from here where it works and that nothing leaves: no mail, no telephone, no other machine.
$around = [
    'DB_DATABASE' => $options['database'], 'REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => (string) $redis, 'REDIS_PASSWORD' => '', 'QUEUE_CONNECTION' => 'redis', 'CACHE_STORE' => 'redis', 'SESSION_DRIVER' => 'array',
    'MAIL_MAILER' => 'array', 'FCM_ENABLED' => 'false', 'HTTPS_PROXY' => 'http://127.0.0.1:9', 'HTTP_PROXY' => 'http://127.0.0.1:9', 'https_proxy' => 'http://127.0.0.1:9', 'http_proxy' => 'http://127.0.0.1:9',
    'NO_PROXY' => '127.0.0.1', 'no_proxy' => '127.0.0.1', 'APP_CONFIG_CACHE' => $own.'/no-config.php', 'LOG_CHANNEL' => 'single', 'PAUSE' => (string) $options['pause'],
    // The invented year left more open in the largest office than is let through in one, and here more is given all the time.
    'WORKFORCE_OPEN_ORDERS' => '1000000',
];

$start = static function (array $command, array $with = []) use (&$started, $around, $backend): Process {
    $started[] = $process = new Process($command, $backend, $with + $around, timeout: null);
    $process->start();

    return $process;
};
$end = static function (Process ...$these) use (&$started): void {
    array_map(static fn (Process $one): mixed => $one->signal(SIGTERM), array_filter($these, static fn (Process $one): bool => $one->isRunning()));
    array_map(static fn (Process $one): mixed => $one->stop(60), $these);
    $started = array_values(array_filter($started, static fn (Process $one): bool => ! in_array($one, $these, true)));
};
$lane = static fn (string $do, string ...$with): array => [PHP_BINARY, __DIR__.'/workforce-lane.php', '--do='.$do, ...$with];
$said = static function (Process $process) use (&$started): string {
    $process->wait();
    $started = array_values(array_filter($started, static fn (Process $one): bool => $one !== $process));

    if (! $process->isSuccessful()) {
        fwrite(STDERR, mb_substr($process->getOutput().$process->getErrorOutput(), -1500)."\n");
        exit(1);
    }

    return trim($process->getOutput());
};
/** The lane, and beside it one worker for what its work gives to the other queues, as those have theirs in production. */
$work = static function (int $many) use ($start, $given): array {
    $worker = static fn (string $queue, int $nice): Process => $start(['nice', '-n', (string) $nice, PHP_BINARY, 'artisan', 'queue:work', 'redis', '--queue='.$queue, '--sleep=3', '--tries='.$given['tries'], '--timeout='.$given['timeout'], '--memory='.$given['memory']]);

    return [...array_map(static fn (): Process => $worker('workforce', (int) $given['nice']), range(1, $many)), $worker('notifications,default,sync,exports,legal,strategy', 0)];
};
$opened = null;
/** Redis, the far end of the prepared answers, the offices and who works in them; once, and only where something is measured. */
$open = static function () use (&$opened, $own, $redis, $gateway, $start, $lane, $said): array {
    if ($opened === null) {
        is_dir($own) || mkdir($own);
        $start(['redis-server', '--port', (string) $redis, '--bind', '127.0.0.1', '--save', '', '--appendonly', 'no', '--dir', $own]);
        $start([PHP_BINARY, '-S', "127.0.0.1:{$gateway}", __DIR__.'/workforce-lane.php'], ['PHP_CLI_SERVER_WORKERS' => '6']);

        foreach ([$redis, $gateway] as $door) {
            for ($n = 0; $n < 100 && ! ($there = @fsockopen('127.0.0.1', $door)); $n++) {
                usleep(100_000);
            }

            if (! ($there ?? false)) {
                fwrite(STDERR, "Nothing answers on a port of its own: is redis-server there?\n");
                exit(1);
            }

            fclose($there);
        }

        $opened = explode(',', $said($start($lane('staff', '--gateway=http://127.0.0.1:'.$gateway))));
        DB::statement('vacuum analyze workforce_orders, workforce_runs, tasks');
    }

    return $opened;
};
/** Numbers of the pieces already given, so that none is asked for a second time. */
$next = static fn (): int => 50 + (int) DB::selectOne("select coalesce(max(substring(title from 'Invented work (\\d+)')::int), 0) as n from tasks where title like 'Invented work %'")->n;
$now = static fn (): string => (string) DB::selectOne('select clock_timestamp() as at')->at;
/** What the lane did between two moments, as the database saw it, in seconds. */
// Only what was given since then: a stop lays work by that goes on in a later part, and would be told as having taken all that time.
$did = static function (string $since, string $from, string $to, ?int $office = null): array {
    $row = DB::selectOne(<<<'SQL'
        with one as (
            select run_id, min(at) filter (where state = 'queued') as given, min(at) filter (where state = 'running') as begun, max(at) filter (where state = 'ended') as done
            from bench_runs_seen where (?::bigint is null or office_id = ?::bigint) group by run_id having min(at) filter (where state = 'queued') >= ?
        )
        select count(*) filter (where given between ? and ?) as given, count(*) filter (where begun between ? and ?) as begun, count(*) filter (where done between ? and ?) as done,
            percentile_cont(array[0.5, 0.95]) within group (order by extract(epoch from begun - given)) filter (where begun between ? and ?) as waits,
            percentile_cont(array[0.5, 0.95]) within group (order by extract(epoch from done - begun)) filter (where done between ? and ?) as takes,
            extract(epoch from ?::timestamptz - ?::timestamptz) as seconds
        from one
        SQL, [$office, $office, $since, ...array_merge(...array_fill(0, 5, [$from, $to])), $to, $from]);
    $two = static fn (?string $said): array => $said === null ? [null, null] : array_map(static fn (string $one): float => round((float) $one, 2), explode(',', trim($said, '{}')));

    return ['given' => (int) $row->given, 'begun' => (int) $row->begun, 'done' => (int) $row->done, 'waits' => $two($row->waits), 'takes' => $two($row->takes), 'seconds' => round((float) $row->seconds)]
        + ['ended' => (object) array_column(DB::select("select coalesce(r.outcome, '-') || case when r.why is null then '' else ': ' || r.why end as how, count(*) as n from bench_runs_seen s join workforce_runs r on r.id = s.run_id where s.state = 'ended' and s.at between ? and ? group by 1", [$from, $to]), 'n', 'how')];
};

// ── The questions ────────────────────────────────────────────────────────────────────

$asks = [
    'business' => [__DIR__.'/api.php', '--part=business', '--later', ...($options['filter'] === '' ? [] : ['--filter='.$options['filter']])],
    'legal' => [__DIR__.'/api.php', '--part=legal', '--later', ...($options['filter'] === '' ? [] : ['--filter='.$options['filter']])],
    'center' => [__DIR__.'/strategy-pages.php', ...($options['page'] === '' ? [] : ['--page='.$options['page']])],
    'workforce' => [__DIR__.'/workforce-pages.php', ...($options['page'] === '' ? [] : ['--page='.$options['page']])],
];

$pass = static function (string $what, string $as) use ($asks, $options, $folder, $start, &$started): array {
    $file = "{$folder}/{$what}-{$as}.json";

    if (! is_file($file)) {
        // A cache of its own: it is emptied between two questions.
        $asked = $start([PHP_BINARY, ...$asks[$what], '--database='.$options['database'], '--json='.$file, '--runs='.$options['runs']], ['CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'NO_PROXY' => '', 'no_proxy' => '']);
        $asked->wait();
        $started = array_values(array_filter($started, static fn (Process $one): bool => $one !== $asked));
        file_put_contents("{$folder}/{$what}-{$as}.txt", $asked->getOutput().$asked->getErrorOutput());

        if (! is_file($file)) {
            fwrite(STDERR, "{$what}, {$as}: ".mb_substr($asked->getOutput().$asked->getErrorOutput(), -1500)."\n");
            exit(1);
        }
    }

    $said = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $pages = isset($said['pages']);

    return [
        'load' => is_array($said['load'] ?? null) ? implode(' to ', $said['load']) : (string) round((float) ($said['load'] ?? 0), 1),
        'failed' => count((array) ($said['failed'] ?? $said['broken'] ?? [])),
        'told' => array_map(static fn (array $one): array => $pages
            ? ['time' => max((float) $one['first'], (float) ($one['next'] ?? 0)), 'budget' => (float) ($one['budget'] ?? 1000), 'asked' => (int) ($one['statements'] ?? 0)]
            : ['time' => (float) $one['p50'], 'budget' => (float) $one['target'], 'asked' => (int) $one['queries']], $pages ? $said['pages'] : $said['results']),
    ];
};

$broken = 0;
$idle = false;
$text = [];
$in = static fn (?float $of, string $unit = ''): string => $of === null ? '–' : number_format($of, $of < 10 ? 1 : 0).$unit;

foreach (array_intersect($parts, array_keys($asks)) as $what) {
    $file = "{$folder}/{$what}.json";

    if (! is_file($file)) {
        $offices = $open();
        $before = $pass($what, 'alone');

        if (! is_file("{$folder}/{$what}-beside.json")) {
            $from = $now();
            $feeds = $start($lane('feed', '--offices='.implode(',', $offices), '--from='.$next()));
            $running = [...$work($workers), $feeds, $start($lane('clock'))];
            sleep(5);
        }

        $beside = $pass($what, 'beside');

        if (isset($running)) {
            // Beside a lane that ran empty nothing was measured.
            if (! $feeds->isRunning()) {
                unlink("{$folder}/{$what}-beside.json");
                fwrite(STDERR, "{$what}: no work was given any more.\n");
                $said($feeds);
                exit(1);
            }

            file_put_contents("{$folder}/{$what}-lane.json", json_encode($did($from, $from, $now())));
            $end(...$running);
            unset($running);
            // What nobody took any more is not left over for whoever comes next.
            DB::update("update workforce_runs set not_before = now() + interval '30 days' where state <> 'ended'");
        }

        $after = $pass($what, 'after');
        $rows = [];

        foreach (array_intersect_key($before['told'], $beside['told'], $after['told']) as $name => $one) {
            $times = [$one['time'], $after['told'][$name]['time']];
            $rows[$name] = ['budget' => $one['budget'], 'asked' => $one['asked'], 'alone' => min($times), 'and' => max($times), 'beside' => $beside['told'][$name]['time'],
                'more' => max(0, $beside['told'][$name]['asked'] - max($one['asked'], $after['told'][$name]['asked']))];
        }

        file_put_contents($file, json_encode([
            'load' => [$before['load'], $beside['load'], $after['load']], 'failed' => $before['failed'] + $beside['failed'] + $after['failed'], 'runs' => $options['runs'],
            'lane' => json_decode((string) @file_get_contents("{$folder}/{$what}-lane.json"), true), 'workers' => $workers, 'rows' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    }

    $told = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    $was = json_decode((string) (@file_get_contents("{$folder}/before-{$what}.json") ?: '{}'), true);
    $was = array_map(static fn (array $one): float => (float) ($one['p50'] ?? max($one['first'], $one['next'])), $was['results'] ?? $was['pages'] ?? []);
    [$rows, $did_] = [$told['rows'], $told['lane'] ?? ['done' => 0, 'seconds' => 0]];
    $over = array_filter($rows, static fn (array $row): bool => $row['alone'] > $row['budget']);
    $only = array_filter($rows, static fn (array $row): bool => $row['and'] <= $row['budget'] && $row['beside'] > $row['budget']);
    $ratios = array_map(static fn (array $row): float => $row['beside'] / max(1, $row['alone']), array_values($rows));
    sort($ratios);
    $broken += $told['failed'];
    $idle = $idle || $did_['done'] === 0;
    uasort($rows, static fn (array $a, array $b): int => $b['beside'] / $b['budget'] <=> $a['beside'] / $a['budget']);
    $text[$what] = sprintf('%d asked, %d requests each. Over the budget alone: %d. Over it only beside the employees: %d%s. Beside them the middle one takes %s times as long. %d workers finished %s pieces of work in %s seconds. %s Load before, beside, after: %s.',
        count($rows), $told['runs'], count($over), count($only), $only === [] ? '' : ' ('.implode(', ', array_keys($only)).')', number_format($ratios[intdiv(count($ratios), 2)] ?? 0, 2), $told['workers'], number_format($did_['done']), number_format($did_['seconds']),
        // More than chance: an answer that is kept was let go because somebody works, or a page asks once for each piece of work.
        ($more = array_filter($rows, static fn (array $row): bool => ($row['more'] ?? 0) > 3)) === [] ? 'No question asks the database more beside them.' : 'More is asked of the database beside them: '.implode(', ', array_map(static fn (string $name, array $row): string => "{$name} ({$row['more']})", array_map(strval(...), array_keys($more)), $more)).'.',
        implode(', ', $told['load']))
        ."\n\n| ".(in_array($what, ['center', 'workforce'], true) ? 'Page' : 'Case')." | Budget, ms | Release before | Alone, twice | Beside the employees | Questions |\n|---|---:|---:|---:|---:|---:|\n"
        .implode("\n", array_map(static fn (string $name, array $row): string => sprintf('| %s | %s | %s | %s and %s | %s | %d |', preg_replace('/^(strategy|workforce)\./', '', $name), $in($row['budget']), $in($was[$name] ?? null), $in($row['alone']), $in($row['and']), $in($row['beside']), $row['asked']), array_map(strval(...), array_keys($rows)), $rows));
    printf("%s: %d asked, over the budget alone %d, only beside the employees %d; %d pieces of work done beside them.\n", $what, count($rows), count($over), count($only), $did_['done']);
}

// ── The queue ────────────────────────────────────────────────────────────────────────

if (in_array('queue', $parts, true)) {
    $file = $folder.'/queue.json';
    $told = json_decode((string) (@file_get_contents($file) ?: '{}'), true);
    $keep = static function (string $name, array $one) use (&$told, $file): void {
        $told[$name] = $one + ['load' => round(sys_getloadavg()[0], 1)];
        file_put_contents($file, json_encode($told, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
    };
    $clear = static fn () => DB::update("update workforce_runs set not_before = now() + interval '30 days' where state <> 'ended'");
    $rests = static function (int $seconds): void {
        for ($until = microtime(true) + $seconds; microtime(true) < $until && (int) DB::selectOne("select count(*) as n from workforce_runs where state <> 'ended' and not_before is null")->n > 0;) {
            usleep(200_000);
        }
    };

    if (! isset($told['idle'])) {
        // Nobody else asks for anything: ten pieces, each given when the one before is done.
        $offices = $open();
        $running = $work($workers);
        sleep(4);
        $from = $now();

        for ($n = 0, $at = $next(); $n < 10; $n++) {
            $said($start($lane('give', '--offices='.$offices[$n % count($offices)], '--from='.($at + $n * 4), '--count=1')));
            $rests(60);
        }

        $keep('idle', $did($from, $from, $now()));
        $end(...$running);
        $clear();
    }

    // Before anything is stopped: what a stop lays by goes on a minute later, and would take the workers from both.
    if (! isset($told['three beside many'])) {
        $offices = $open();
        $from = $now();
        $said($start($lane('give', '--offices='.$offices[0], '--from='.$next(), '--count='.($many = min(300, $options['seconds'] * 3)))));
        $said($start($lane('give', '--offices='.$offices[1], '--from='.$next(), '--count=3')));
        $running = $work($workers);
        sleep($options['seconds']);
        $to = $now();
        $keep('three beside many', ['many' => $many, 'three' => $did($from, $from, $to, (int) $offices[1]), 'of_many' => $did($from, $from, $to, (int) $offices[0])]);
        $end(...$running);
        $clear();
    }

    foreach (['one worker' => [1, 0], 'all workers' => [$workers, 0], 'prepared, one worker' => [1, 1], 'prepared, all workers' => [$workers, 1]] as $name => [$many, $words]) {
        if (isset($told[$name])) {
            continue;
        }

        $offices = $open();
        $since = $now();
        // So many are given at once that they last; they wait before anybody comes for them.
        $said($start($lane('give', '--offices='.implode(',', $offices), '--from='.$next(), '--count='.($give ??= max(40, (int) ceil($options['seconds'] * 1.5))), '--words='.$words)));
        $running = $work($many);
        $looks = $words === 0 && $many > 1 ? $start($lane('look', '--offices='.$offices[0], '--told='.$own.'/look.json')) : null;
        // The first call of each worker reads the platform from the disk.
        sleep(5);
        $from = $now();
        sleep($options['seconds']);
        $to = $now();

        if ($looks !== null) {
            $end($looks);
            $keep('looks', (array) json_decode((string) @file_get_contents($own.'/look.json'), true));
        }

        $keep($name, ['workers' => $many, 'pause' => $words * $options['pause'], 'worded' => (int) DB::selectOne(
            "select count(*) as n from workforce_run_steps where key = 'words' and state = 'done' and ended_at between ? and ?", [$from, $to],
        )->n] + $did($since, $from, $to));

        if ($many > 1) {
            $keep('stop'.($words === 1 ? ', prepared' : ''), json_decode($said($start($lane('stop'))), true));
        }

        $end(...$running);
        $clear();
    }

    $middle = static function (array $of, float $at): ?float {
        sort($of);

        return $of === [] ? null : $of[(int) min(count($of) - 1, floor(count($of) * $at))];
    };
    $lines = ['| | Pieces done in a minute | Given to begun, middle | slowest twentieth | Begun to done, middle | slowest twentieth |', '|---|---:|---:|---:|---:|---:|'];
    $row = static fn (string $name, array $one, bool $rate = true): string => sprintf('| %s | %s | %s | %s | %s | %s |', $name, $rate ? $in($one['done'] / max(1, $one['seconds']) * 60) : '–', $in($one['waits'][0], ' s'), $in($one['waits'][1], ' s'), $in($one['takes'][0], ' s'), $in($one['takes'][1], ' s'));
    $lines[] = $row('One piece at a time, nothing else waits', $told['idle'], false);

    foreach (['one worker' => 'One worker, a queue that does not end', 'all workers' => "All {$workers} workers, the same", 'prepared, one worker' => 'One worker, with a prepared answer of '.$options['pause'].' s', 'prepared, all workers' => "All {$workers} workers, with a prepared answer of {$options['pause']} s"] as $name => $as) {
        $lines[] = $row($as, $told[$name]);
    }

    $lines[] = $row("An office with 3 pieces beside one with {$told['three beside many']['many']}", $told['three beside many']['three'], false);
    $lines[] = $row("The office with {$told['three beside many']['many']}, those that were begun", $told['three beside many']['of_many']);
    $looks = $told['looks'];
    $text['queue'] = implode("\n", $lines)."\n\n".(($looks['after'] ?? []) === [] ? "- Nobody who looked was told of an event in this time: it was too short.\n"
        : sprintf("- An event is with somebody who looks %s ms after it happened (middle; slowest twentieth %s ms, of %d events). The page asks again %s seconds after each answer, and an answer takes %s ms.\n", $in($middle($looks['after'], 0.5)), $in($middle($looks['after'], 0.95)), count($looks['after']), $looks['every'], $in($middle($looks['asked'], 0.5))))
        .implode("\n", array_map(static fn (string $of, string $as): string => sprintf('- A stop of everything %s: said in %s ms, and %s ms after it was pressed nothing works any more (%d were at work).', $as, $in($told[$of]['said_ms']), $in($told[$of]['rests_ms']), $told[$of]['working']), ['stop', 'stop, prepared'], ['while employees read the books', 'while they wait for a prepared answer']))
        .sprintf("\n- A prepared answer put the result of %d pieces into words with one worker and of %d with all of them.", $told['prepared, one worker']['worded'], $told['prepared, all workers']['worded'])
        ."\n- Load at the end of each: ".implode(', ', array_map(static fn (string $name): string => $name.' '.$told[$name]['load'], ['one worker', 'all workers', 'prepared, all workers'])).'.';
    // Without them the two rows with prepared answers would say what they do not hold.
    $broken += $told['prepared, one worker']['worded'] + $told['prepared, all workers']['worded'] === 0 ? 1 : 0;
    $broken += count($told['stop']['problems']) + count($told['stop, prepared']['problems']);
    $idle = $idle || $told['all workers']['done'] === 0;
    printf("queue: %d pieces in %d seconds with all, %d with one.\n", $told['all workers']['done'], $told['all workers']['seconds'], $told['one worker']['done']);
}

foreach ($text as $what => $table) {
    file_put_contents("{$folder}/{$what}.md", $table."\n");
}

exit($broken > 0 ? 1 : ($idle ? 2 : 0));
