<?php

declare(strict_types=1);

/*
 * The test files that took longest, out of what PHPUnit wrote: `php tests/longest.php times.xml`.
 *
 * `tests/shard.php` deals the files out by their size. Where a small file takes long, one part of the pipeline waits
 * for another, and its place is in the list there.
 */
$from = $argv[1] ?? '';

if (! is_file($from) || filesize($from) === 0) {
    echo "Nothing was written about the time of these tests.\n";

    exit(0);
}

$took = [];

foreach (simplexml_load_file($from)->xpath('//testcase') ?: [] as $case) {
    $class = (string) $case['class'];
    $took[$class] = ($took[$class] ?? 0.0) + (float) $case['time'];
}

arsort($took);
printf("%d classes, %.1f minutes\n", count($took), array_sum($took) / 60);

foreach (array_slice($took, 0, 20) as $class => $seconds) {
    printf("%6.0f s  %s\n", $seconds, $class);
}
