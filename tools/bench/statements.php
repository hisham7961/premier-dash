#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * One benchmark case, with every statement it runs timed.
 *
 * `tools/bench/api.php` answers "how long does this request take". This answers "where does that
 * time go", which is what a published root cause needs. Each case is the same real HTTP request
 * the benchmark sends; the request is sent once to warm, then once with the query log on.
 *
 *   php tools/bench/statements.php 'revenue by product'
 *   php tools/bench/statements.php 'revenue by product' 6        # EXPLAIN ANALYZE statement 6
 *   php tools/bench/statements.php 'insights' dupes              # statements run more than once
 *   php tools/bench/statements.php 'insights' jit17              # statement 17, with and without JIT
 *
 * The JIT mode exists because a plan whose cost estimate is far above `jit_above_cost` can spend
 * more on compilation than compilation saves, and that is a thing to measure rather than assume.
 */

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

config(['database.connections.pgsql.database' => getenv('PREMIER_BENCH_DATABASE') ?: 'premier_bench']);
DB::purge('pgsql');

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$user = User::query()->findOrFail(1);
$token = $user->createToken('statements-'.bin2hex(random_bytes(4)))->plainTextToken;
$kernel = $app->make(HttpKernel::class);

$span = DB::selectOne('select min(invoice_date) as first, max(invoice_date) as last from invoices');

if ($span === null || $span->last === null) {
    fwrite(STDERR, "No invoices in this database. Load it with tools/bench/dataset.php first.\n");
    exit(1);
}

$last = new DateTimeImmutable((string) $span->last);
$first = new DateTimeImmutable((string) $span->first);

$period = [
    'quarter' => [$last->modify('-2 months')->modify('first day of this month')->format('Y-m-d'), $last->format('Y-m-d')],
    'year' => [$last->modify('-1 year')->modify('+1 day')->format('Y-m-d'), $last->format('Y-m-d')],
    'all' => [$first->format('Y-m-d'), $last->format('Y-m-d')],
];

$range = static fn (string $key): string => 'range=custom&start='.$period[$key][0].'&end='.$period[$key][1];

$cases = [
    'revenue by product' => '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=qty_invoiced&dimensions[]=product&sort=revenue&direction=desc&limit=50&totals=1',
    'revenue by customer' => '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=order_count&dimensions[]=customer&sort=revenue&direction=desc&limit=50&totals=1',
    'revenue by month' => '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=order_count&grain=month&totals=1',
    'all history by month' => '/api/v1/analytics/query?'.$range('all').'&metrics[]=revenue&metrics[]=order_count&grain=month&limit=100&totals=1',
    'customers page 1' => '/api/v1/customers?'.$range('year').'&per_page=25',
    'customers by balance' => '/api/v1/customers?'.$range('year').'&per_page=25&sort=balance',
    'product ranking' => '/api/v1/statistics/panels/product_ranking?'.$range('year'),
    'sales by customer' => '/api/v1/reports/sales_by_customer?'.$range('year').'&per_page=50',
    'sales by product' => '/api/v1/reports/sales_by_product?'.$range('year').'&per_page=50',
    'insights' => '/api/v1/insights?'.$range('year'),
];

$wanted = $argv[1] ?? '';

if (! array_key_exists($wanted, $cases)) {
    fwrite(STDERR, "Usage: php tools/bench/statements.php <case> [N|dupes|jitN]\nCases:\n  ".implode("\n  ", array_keys($cases))."\n");
    exit(1);
}

$send = static function (string $url) use ($app, $kernel, $token): array {
    $app->forgetScopedInstances();
    Auth::forgetGuards();

    $request = Request::create($url, 'GET');
    $request->headers->set('Accept', 'application/json');
    $request->headers->set('Authorization', 'Bearer '.$token);

    $start = microtime(true);
    $response = $kernel->handle($request);

    return ['status' => $response->getStatusCode(), 'ms' => (microtime(true) - $start) * 1000];
};

$url = $cases[$wanted];
$send($url);

DB::flushQueryLog();
DB::enableQueryLog();
$result = $send($url);
DB::disableQueryLog();

$log = DB::getQueryLog();
$mode = (string) ($argv[2] ?? '');

printf("CASE %s  http=%d wall=%.1f ms\n", $wanted, $result['status'], $result['ms']);

$total = 0.0;

foreach ($log as $index => $statement) {
    $total += (float) $statement['time'];

    if ($mode === '') {
        printf("%2d %8.1f ms  %s\n", $index + 1, (float) $statement['time'],
            mb_substr((string) preg_replace('/\s+/', ' ', (string) $statement['query']), 0, 170));
    }
}

printf("   %8.1f ms  SQL total across %d statements (%.0f%% of wall)\n",
    $total, count($log), $total / max($result['ms'], 0.001) * 100);

if ($mode === 'dupes') {
    $seen = [];

    foreach ($log as $index => $statement) {
        $seen[md5((string) $statement['query'].'|'.json_encode($statement['bindings']))][] = $index + 1;
    }

    foreach ($seen as $where) {
        if (count($where) > 1) {
            printf("REPEATED %d times (statements %s): %s\n", count($where), implode(',', $where),
                mb_substr((string) preg_replace('/\s+/', ' ', (string) $log[$where[0] - 1]['query']), 0, 120));
        }
    }

    exit(0);
}

if (str_starts_with($mode, 'jit')) {
    $statement = $log[(int) substr($mode, 3) - 1];

    foreach (['on', 'off'] as $jit) {
        DB::statement("set jit = {$jit}");
        $times = [];

        for ($run = 0; $run < 9; $run++) {
            $started = microtime(true);
            DB::select($statement['query'], $statement['bindings']);
            $times[] = (microtime(true) - $started) * 1000;
        }

        sort($times);
        printf("jit=%-3s median %8.1f ms  (%s)\n", $jit, $times[4],
            implode(', ', array_map(static fn (float $t): string => sprintf('%.0f', $t), $times)));
    }

    DB::statement('set jit = on');

    exit(0);
}

if ($mode !== '') {
    $statement = $log[(int) $mode - 1];

    echo "\n--- EXPLAIN ANALYZE statement {$mode} ---\n";

    foreach (DB::select('explain (analyze, buffers) '.$statement['query'], $statement['bindings']) as $line) {
        $row = (array) $line;
        echo array_values($row)[0], "\n";
    }
}
