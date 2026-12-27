<?php

declare(strict_types=1);

/*
 * The invented business, in a database, in one of three sizes.
 *
 *   export DB_DATABASE=pd_mine                      # the name must start with pd_
 *   php tools/v7/world/Make.php small > tokens.json
 *
 * `small` and `usual` go on top of the world of tools/screens/demo/legal.php: name its tokens in DEMO_TOKENS, and they
 * are written out again with those of the center. Everything passes the intake as a connector would bring it.
 * `large` needs only a migrated database, and goes round the intake: see Large.php.
 *
 * What was made, in how many seconds, with how many rows of each dataset, is told where errors are told. The same day
 * and size give the same world, wherever and however often it is made.
 */

$size = $argv[1] ?? '';

if (! in_array($size, ['small', 'usual', 'large'], true)) {
    fwrite(STDERR, "Say which: small, usual or large.\n");
    exit(1);
}

$began = microtime(true);
ini_set('memory_limit', '2G');
register_shutdown_function(static fn () => fwrite(STDERR, sprintf("\n%s, %d seconds, at most %d MB\n", $size, microtime(true) - $began, memory_get_peak_usage(true) / 1_048_576)));

if ($size === 'large') {
    require __DIR__.'/Large.php';
} else {
    putenv("DEMO_SIZE={$size}");
    putenv('DEMO_PART='.(getenv('DEMO_PART') ?: 'e_'));
    chdir(dirname(__DIR__, 3).'/backend');
    require dirname(__DIR__, 2).'/screens/demo/legal.php';
}
