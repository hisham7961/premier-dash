<?php

declare(strict_types=1);

/*
 * The test files of one part of the suite, one per line: `php tests/shard.php 3/8`.
 *
 * The pipeline runs the parts side by side, each with a database of its own. Every file phpunit.xml
 * would find is in exactly one part, so the parts together are the whole suite. The largest files are
 * dealt out first, each to the part that has the least so far, which keeps them about as long.
 */
[$part, $of] = array_map(intval(...), explode('/', $argv[1] ?? '') + [1 => 0]);

if ($part < 1 || $of < $part) {
    fwrite(STDERR, "Usage: php tests/shard.php PART/PARTS\n");

    exit(1);
}

$files = [];

foreach (['Unit', 'Feature', 'Architecture'] as $suite) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/'.$suite, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), 'Test.php')) {
            $files['tests/'.substr($file->getPathname(), strlen(__DIR__) + 1)] = $file->getSize();
        }
    }
}

ksort($files);
arsort($files);

$held = array_fill(1, $of, 0);
$mine = [];

foreach ($files as $path => $size) {
    $lightest = array_search(min($held), $held, true);
    $held[$lightest] += $size;

    if ($lightest === $part) {
        $mine[] = $path;
    }
}

sort($mine);
echo implode("\n", $mine), "\n";
