#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What a reader waits for while the lane `research` reads public pages.
 *
 * The same questions are asked three times: alone, beside the lane, and alone again. The lane is `research-walk.php`,
 * as many workers as production gives it and at the same low priority, over a server of its own on this machine, and
 * it does not rest between two pages.
 *
 *   php tools/bench/beside-research.php --database=premier_bench_strategy --folder=storage/bench
 *   php tools/bench/beside-research.php --database=premier_bench_strategy --folder=storage/bench --what=center --runs=3
 *
 * `--what` is `center`, `business` and `legal`, or some of them: the pages of `strategy-pages.json` as they open, and
 * the two halves of the table that was published before the center. What it met stands in the folder, a file for each
 * pass, and as tables in `speed.md`.
 *
 * It ends with 2 where the lane read nothing while the pages were asked, and with 1 where something did not answer. A
 * page that is over its budget is told by name and changes nothing about that: the figures are what this is for.
 */

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Process\Process;

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$options = ['database' => '', 'folder' => '', 'what' => 'center,business,legal', 'runs' => 3, 'workers' => 0, 'filter' => '', 'page' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? (int) $matches[2] : $matches[2];
}

if ($options['database'] === '' || $options['folder'] === '') {
    fwrite(STDERR, "--database and --folder have to be named.\n");
    exit(1);
}

$given = (array) config('horizon.environments.production.supervisor-research') + (array) config('horizon.defaults.supervisor-research');
$workers = $options['workers'] ?: (int) $given['maxProcesses'];
$folder = str_starts_with($options['folder'], '/') ? $options['folder'] : getcwd().'/'.$options['folder'];
is_dir($folder) || mkdir($folder, 0755, true);
$web = sys_get_temp_dir().'/walk-'.bin2hex(random_bytes(4));

/** @var list<Process> $started */
$started = [];
register_shutdown_function(static function () use (&$started, $web): void {
    foreach ($started as $process) {
        $process->stop(10);
    }

    array_map(unlink(...), glob($web.'/*') ?: []);
    is_dir($web) && rmdir($web);
});

$start = static function (array $command) use (&$started): Process {
    $started[] = $process = new Process($command, timeout: null);
    $process->start();

    return $process;
};

/** One pass over one part, told as `name => [first or p50, next or null, budget, statements]`. */
$pass = static function (string $what, string $as) use ($options, $folder): array {
    $file = "{$folder}/{$what}-{$as}.json";
    @unlink($file);
    $asked = new Process([PHP_BINARY, ...($what === 'center'
        ? [__DIR__.'/strategy-pages.php', ...($options['page'] === '' ? [] : ['--page='.$options['page']])]
        : [__DIR__.'/api.php', '--part='.$what, '--later', ...($options['filter'] === '' ? [] : ['--filter='.$options['filter']])]), '--database='.$options['database'], '--runs='.$options['runs'], '--json='.$file], timeout: null);
    $asked->run();
    file_put_contents("{$folder}/{$what}-{$as}.txt", $asked->getOutput().$asked->getErrorOutput());

    if (! is_file($file)) {
        fwrite(STDERR, mb_substr($asked->getOutput().$asked->getErrorOutput(), -1500));
        exit(1);
    }

    $said = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    return [
        'load' => $said['load'], 'broken' => $what === 'center' ? (int) ($asked->getExitCode() !== 0) : count($said['failed']),
        'told' => $what === 'center'
            ? array_combine(array_map(static fn (string $page): string => substr($page, 9), array_keys($said['pages'])), array_map(static fn (array $one): array => [...array_intersect_key($one, array_flip(['first', 'next', 'budget', 'statements', 'again', 'mb', 'slowest'])), 'time' => max($one['first'], $one['next'])], array_values($said['pages'])))
            : array_map(static fn (array $one): array => ['time' => $one['p50'], 'budget' => $one['target'], 'work' => $one['work'], 'statements' => $one['queries'] ?? 0], $said['results']),
    ];
};

$start([PHP_BINARY, __DIR__.'/research-walk.php', '--database='.$options['database'], '--serve='.$web]);

for ($n = 0; $n < 100 && ! is_file($web.'/ready'); $n++) {
    usleep(200_000);
}

$parts = explode(',', $options['what']);
$text = $read = [];
$broken = 0;

foreach ($parts as $what) {
    $before = $pass($what, 'alone');
    $lane = [];

    for ($n = 0; $n < $workers; $n++) {
        $lane[] = $start(['nice', '-n', (string) $given['nice'], PHP_BINARY, '-d', 'memory_limit='.$given['memory'].'M', __DIR__.'/research-walk.php', '--database='.$options['database'], '--folder='.$web, '--worker='.$n, '--of='.$workers, "--told={$web}/{$n}.told"]);
    }

    $from = microtime(true);
    $beside = $pass($what, 'beside');
    $took = microtime(true) - $from;

    foreach ($lane as $one) {
        $one->stop(60);
    }

    $did = array_map(static fn (int $n): array => (array) json_decode((string) @file_get_contents("{$web}/{$n}.told"), true), range(0, $workers - 1));
    $read[$what] = [...array_combine($of = ['pages', 'not_read', 'changes', 'broke'], array_map(static fn (string $one): int => array_sum(array_column($did, $one)), $of)), 'seconds' => (int) round($took), 'because' => array_values(array_filter(array_column($did, 'because')))];
    array_map(unlink(...), glob($web.'/*.told') ?: []);
    $after = $pass($what, 'after');
    $broken += $before['broken'] + $beside['broken'] + $after['broken'];
    $rows = [];

    foreach ($before['told'] as $name => $one) {
        if (isset($beside['told'][$name], $after['told'][$name])) {
            $rows[$name] = ['alone' => min($one['time'], $after['told'][$name]['time']), 'and' => max($one['time'], $after['told'][$name]['time']), 'beside' => $beside['told'][$name]['time'], 'of' => $one];
        }
    }

    file_put_contents("{$folder}/{$what}.json", json_encode(['read' => $read[$what], 'load' => [$before['load'], $beside['load'], $after['load']], 'rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    $over = array_filter($rows, static fn (array $row): bool => $row['alone'] > $row['of']['budget']);
    $only = array_filter($rows, static fn (array $row): bool => $row['and'] <= $row['of']['budget'] && $row['beside'] > $row['of']['budget']);
    $said = static fn (mixed $load): string => is_array($load) ? implode('–', $load) : number_format((float) $load, 1);
    $text[] = "## {$what}\n\n".sprintf('%d asked, %d requests each. Over the budget alone: %d. Over it only beside the lane: %d. The lane read %s pages in %d seconds and found %s changes; %d rounds broke. Load before, beside, after: %s.', count($rows), $options['runs'], count($over), count($only), number_format($read[$what]['pages']), $read[$what]['seconds'], number_format($read[$what]['changes']), $read[$what]['broke'], implode(', ', array_map($said, [$before['load'], $beside['load'], $after['load']])));
    uasort($rows, static fn (array $a, array $b): int => $b['beside'] / $b['of']['budget'] <=> $a['beside'] / $a['of']['budget']);
    $text[] = $what === 'center'
        ? "| Page | Budget, ms | First reader after a change | Next reader | Beside the lane | Statements | Slowest answer |\n|---|---:|---:|---:|---:|---:|---|"
        : "| Case | Budget, ms | Alone, twice | Beside the lane | Beside against alone | Work | Statements |\n|---|---:|---:|---:|---:|---:|---:|";
    $lines = [];

    foreach ($rows as $name => $row) {
        $in = static fn (float $ms): string => number_format($ms);
        $lines[] = $what === 'center'
            ? sprintf('| %s | %s | %s | %s | %s | %d | `%s` |', $name, $in($row['of']['budget']), $in($row['of']['first']), $in($row['of']['next']), $in($row['beside']), $row['of']['statements'], $row['of']['slowest'])
            : sprintf('| %s | %s | %s and %s | %s | %.2f | %s | %d |', $name, $in($row['of']['budget']), $in($row['alone']), $in($row['and']), $in($row['beside']), $row['beside'] / max(1, $row['and']), $in((float) $row['of']['work']), $row['of']['statements']);
    }

    $text[array_key_last($text)] .= "\n".implode("\n", $lines);
    printf("%s: %d asked, over the budget alone %d, only beside the lane %d; %d pages read beside them.\n", $what, count($rows), count($over), count($only), $read[$what]['pages']);
}

file_put_contents($folder.'/speed.md', implode("\n\n", $text)."\n");
printf("Written to %s\n", $folder.'/speed.md');

exit($broken > 0 ? 1 : (min(array_column($read, 'pages')) === 0 ? 2 : 0));
