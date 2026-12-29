<?php

declare(strict_types=1);

/*
 * The application over a demonstration database, for a tour that opens more pages in a minute than a
 * person does in an hour. `tour.mjs` starts it and stops it. By hand:
 *
 *   cd backend && DB_DATABASE=pd_demo PHP_CLI_SERVER_WORKERS=6 php -d opcache.enable_cli=1 \
 *     -S 127.0.0.1:8099 -t public ../tools/screens/tour/serve.php
 *
 * It is the application as it stands, but for two things. There is no limit on how much one person may
 * ask in a minute: those limits have tests of their own, and here each would be a refusal no page has
 * caused. And where TOUR_NOW says a time, it is that time for as long as it runs, so that two releases
 * can be asked on the same day. TOUR_TREE names another tree than the one this file is in. TOUR_HOT names the file a
 * development server of Vite wrote its address into: the pages then take their parts from it and not from the build,
 * so that a change is seen without building. Whoever opens them has to look past the policy for scripts, which names no
 * other port. A tour never says it: what is proven is what was built.
 * It refuses production, and any database whose name does not start with `pd_`.
 */

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

$backend = (getenv('TOUR_TREE') ?: dirname(__DIR__, 3)).'/backend';
$asked = urldecode((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (PHP_SAPI !== 'cli-server') {
    exit("This is started by PHP's own server: see the head of the file.\n");
}

// A picture, a style sheet or a part of the program is a file, and PHP's server hands it over.
if ($asked !== '/' && is_file($backend.'/public'.$asked)) {
    return false;
}

// What a page that is only being read would write is held back in the browser. Where the browser ends before that, it ends here.
if (isset($_SERVER['HTTP_X_ONLY_READ']) && ! in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true) && ! str_ends_with($asked, '/query')) {
    http_response_code(405);
    exit;
}

define('LARAVEL_START', microtime(true));
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $backend.'/public/index.php';
chdir($backend.'/public');

require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';

$app->booted(static function () use ($app): void {
    if ($app->isProduction() || ! str_starts_with(DB::connection()->getDatabaseName(), 'pd_')) {
        http_response_code(503);
        exit('Refused: a tour is made over a demonstration database, whose name starts with pd_.');
    }

    if (is_string($now = getenv('TOUR_NOW')) && $now !== '') {
        // Every answer begins at that time and goes on from there: whoever waits for a lock must see time pass.
        $began = microtime(true);
        $clock = static fn (): CarbonImmutable => (new CarbonImmutable($now))->addMicroseconds((int) ((microtime(true) - $began) * 1_000_000));
        Carbon::setTestNow(static fn (): Carbon => Carbon::instance($clock()));
        CarbonImmutable::setTestNow($clock);
    }

    if (is_string($hot = getenv('TOUR_HOT')) && $hot !== '') {
        $app->make(Vite::class)->useHotFile($hot);
    }

    Closure::bind(function (): void {
        foreach (array_keys($this->limiters) as $name) {
            $this->limiters[$name] = static fn (): Limit => Limit::none();
        }
    }, $app->make(RateLimiter::class), RateLimiter::class)();
});

$app->handleRequest(Request::capture());
