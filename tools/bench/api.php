#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Measure the API against the targets in §50 of the V2 brief.
 *
 * HOW IT MEASURES
 * ---------------
 * Each case is a real request through `Illuminate\Contracts\Http\Kernel`, in this process, with a
 * Sanctum bearer token — so route resolution, authentication, the permission middleware, the
 * form request, the query, the serialisation and the JSON encoding are all inside the figure.
 * Calling a controller method directly would leave most of that out.
 *
 * Between runs the scoped container bindings are forgotten and the auth guards are reset, which
 * is what a worker does between requests. Without it the second request would reuse the first
 * one's resolved company context and read faster than it ever would in production.
 *
 * Rate limiters are replaced with unlimited ones **inside this script only**. The limiters have
 * their own tests; a benchmark that sent 25 analytics requests in four seconds would otherwise be
 * measuring 429s.
 *
 * WHY EVERY CASE ASSERTS SOMETHING
 * --------------------------------
 * A metric whose data is missing answers in about a millisecond, and so does a list with no rows.
 * Both are honest answers from the product and both are worthless as a performance figure. Every
 * case therefore declares what a real answer looks like — a count of figures that must come back
 * in state `ok`, or a number of rows — and a case whose answer does not clear that bar is
 * reported as EMPTY rather than as a time. A fast number against an empty table is the easiest
 * performance score in the world to fabricate by accident.
 *
 * USAGE
 * -----
 *   php tools/bench/api.php --database=premier_bench
 *   php tools/bench/api.php --database=premier_bench --cold
 *   php tools/bench/api.php --database=premier_bench --runs=50 --filter=report
 *   php tools/bench/api.php --database=premier_bench --json=/tmp/warm.json
 *
 * `--cold` flushes the whole cache before every single run, so each cold figure is a complete
 * rebuild rather than a first request that happened to find a partly warm cache.
 */

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

// ── Options ──────────────────────────────────────────────────────────────────────────────────

$options = [
    'database' => 'premier_bench',
    'runs' => 25,
    'user' => 1,
    'filter' => '',
    'json' => '',
    'cold' => false,
    'queries' => false,
];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)(?:=(.*))?$/', $argument, $matches)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $name = $matches[1];
    $value = $matches[2] ?? null;

    if (! array_key_exists($name, $options)) {
        fwrite(STDERR, "Unknown option: --{$name}\n");
        exit(1);
    }

    if (is_bool($options[$name])) {
        $options[$name] = true;

        continue;
    }

    if ($value === null || $value === '') {
        fwrite(STDERR, "--{$name} needs a value.\n");
        exit(1);
    }

    $options[$name] = is_int($options[$name]) ? (int) $value : $value;
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');

// Every limiter this script's cases pass through, made unlimited. Named explicitly rather than
// reached for by reflection, so adding a limiter to a route shows up here as a 429 and not as a
// silently relaxed limit.
foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$user = User::query()->findOrFail((int) $options['user']);
$token = $user->createToken('benchmark-'.bin2hex(random_bytes(4)))->plainTextToken;
$kernel = $app->make(HttpKernel::class);

// ── The period under test ────────────────────────────────────────────────────────────────────
//
// Read from the data rather than assumed. A benchmark whose range falls outside the dataset
// measures how fast the product says "nothing happened", which it does very quickly.

$span = DB::selectOne('select min(invoice_date) as first, max(invoice_date) as last from invoices');

if ($span === null || $span->last === null) {
    fwrite(STDERR, "No invoices in {$options['database']}. Load it with tools/bench/dataset.php first.\n");
    exit(1);
}

$last = new DateTimeImmutable((string) $span->last);
$first = new DateTimeImmutable((string) $span->first);

$period = [
    'month' => [$last->modify('first day of this month')->format('Y-m-d'), $last->format('Y-m-d')],
    'quarter' => [$last->modify('-2 months')->modify('first day of this month')->format('Y-m-d'), $last->format('Y-m-d')],
    'year' => [$last->modify('-1 year')->modify('+1 day')->format('Y-m-d'), $last->format('Y-m-d')],
    'all' => [$first->format('Y-m-d'), $last->format('Y-m-d')],
];

$range = static fn (string $key): string => 'range=custom&start='.$period[$key][0].'&end='.$period[$key][1];

// ── The cases ────────────────────────────────────────────────────────────────────────────────
//
// `target` is the §50 ceiling for the p95, in milliseconds. `ok` is how many figures must come
// back available; `rows` how many rows must come back. A case declares whichever of the two its
// payload has.

$cases = [
    // §50: "Cached dashboard load: p95 under 500 ms."
    'dashboard (month)' => ['GET', '/api/v1/dashboard?'.$range('month'), 500, ['ok' => 6]],
    'dashboard (year)' => ['GET', '/api/v1/dashboard?'.$range('year'), 500, ['ok' => 6]],
    'dashboard (all)' => ['GET', '/api/v1/dashboard?'.$range('all'), 500, ['ok' => 6]],
    'sales (year)' => ['GET', '/api/v1/sales?'.$range('year'), 500, ['ok' => 6]],
    'finance (year)' => ['GET', '/api/v1/finance?'.$range('year'), 500, ['ok' => 6]],
    'inventory' => ['GET', '/api/v1/inventory?'.$range('month'), 500, ['ok' => 3]],

    // §50: "Common analytical query: p95 under 1 second."
    'query: revenue by month' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=order_count&grain=month&totals=1', 1000, ['rows' => 12]],
    'query: revenue by customer' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=order_count&dimensions[]=customer&sort=revenue&direction=desc&limit=50&totals=1', 1000, ['rows' => 50]],
    'query: revenue by product' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=qty_invoiced&dimensions[]=product&sort=revenue&direction=desc&limit=50&totals=1', 1000, ['rows' => 50]],
    'query: margin by brand' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=gross_profit&metrics[]=margin_percent&dimensions[]=brand&sort=revenue&direction=desc&limit=40', 1000, ['rows' => 20]],
    'query: product × month' => ['GET', '/api/v1/analytics/query?'.$range('quarter').'&metrics[]=revenue&dimensions[]=product&grain=month&sort=revenue&direction=desc&limit=100', 1000, ['rows' => 100]],
    'query: YoY by month' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&grain=month&compare=same_period_last_year', 1000, ['rows' => 12]],
    'query: all history by month' => ['GET', '/api/v1/analytics/query?'.$range('all').'&metrics[]=revenue&metrics[]=order_count&grain=month&limit=100&totals=1', 1000, ['rows' => 50]],

    // §50: "Paginated report requests: p95 under 1.5 seconds."
    'report: sales over time' => ['GET', '/api/v1/reports/sales_over_time?'.$range('year').'&grain=month', 1500, ['rows' => 12]],
    'report: sales by customer' => ['GET', '/api/v1/reports/sales_by_customer?'.$range('year').'&per_page=50', 1500, ['rows' => 50]],
    'report: sales by customer p20' => ['GET', '/api/v1/reports/sales_by_customer?'.$range('year').'&per_page=50&page=20', 1500, ['rows' => 50]],
    'report: sales by product' => ['GET', '/api/v1/reports/sales_by_product?'.$range('year').'&per_page=50', 1500, ['rows' => 50]],
    'report: invoices' => ['GET', '/api/v1/reports/invoices?'.$range('year').'&per_page=50', 1500, ['rows' => 50]],
    'report: receivables ageing' => ['GET', '/api/v1/reports/receivables_ageing?'.$range('year').'&per_page=50', 1500, ['rows' => 5]],
    'report: financial summary' => ['GET', '/api/v1/reports/financial_summary?'.$range('year'), 1500, ['rows' => 1]],
    'report: tax summary' => ['GET', '/api/v1/reports/tax_summary?'.$range('year').'&per_page=50', 1500, ['rows' => 1]],
    'report: tax by rate' => ['GET', '/api/v1/reports/tax_by_rate?'.$range('year').'&per_page=50', 1500, ['rows' => 1]],
    'report: inventory balances' => ['GET', '/api/v1/reports/inventory_balances?'.$range('month').'&per_page=50', 1500, ['rows' => 50]],

    // §50: "Customer search: p95 under 500 ms."
    'customers (page 1)' => ['GET', '/api/v1/customers?'.$range('year').'&per_page=25', 500, ['rows' => 25]],
    'customers (page 40)' => ['GET', '/api/v1/customers?'.$range('year').'&per_page=25&page=40', 500, ['rows' => 25]],
    'customers (by balance)' => ['GET', '/api/v1/customers?'.$range('year').'&per_page=25&sort=balance', 500, ['rows' => 25]],
    'customer search: "marina"' => ['GET', '/api/v1/customers?'.$range('year').'&per_page=25&search=marina', 500, ['rows' => 25]],
    'customer search: "crescent hosp"' => ['GET', '/api/v1/customers?'.$range('year').'&per_page=25&search=crescent+hosp', 500, ['rows' => 1]],
    'customer search: no match' => ['GET', '/api/v1/customers?'.$range('year').'&per_page=25&search=zzqqxx', 500, ['rows' => 0]],
    'global search: "marina"' => ['GET', '/api/v1/search?q=marina', 500, ['rows' => 1]],
    'global search: "SKU-000"' => ['GET', '/api/v1/search?q=SKU-000', 500, ['rows' => 1]],

    // The record lists. §50 does not name them; the previous cycle's audit measured them at
    // 700 ms and they are the screens an operator spends the day in, so they are held to that.
    'orders' => ['GET', '/api/v1/orders?per_page=25', 700, ['rows' => 25]],
    'orders (page 100)' => ['GET', '/api/v1/orders?per_page=25&page=100', 700, ['rows' => 25]],
    'invoices' => ['GET', '/api/v1/invoices?per_page=25', 700, ['rows' => 25]],
    'invoices (overdue)' => ['GET', '/api/v1/invoices?per_page=25&overdue=1', 700, ['rows' => 25]],
    'payments' => ['GET', '/api/v1/payments?per_page=25', 700, ['rows' => 25]],
    'products' => ['GET', '/api/v1/products?per_page=25', 700, ['rows' => 25]],
    'stock balances' => ['GET', '/api/v1/inventory/balances?per_page=25', 700, ['rows' => 25]],

    // The analytical workspaces.
    'statistics (catalogue)' => ['GET', '/api/v1/statistics?'.$range('year'), 1000, ['rows' => 3]],
    'panel: revenue over time' => ['GET', '/api/v1/statistics/panels/company_trend?'.$range('year'), 1000, ['rows' => 12]],
    'panel: customer ranking' => ['GET', '/api/v1/statistics/panels/customer_ranking?'.$range('year'), 1000, ['rows' => 10]],
    'panel: product ranking' => ['GET', '/api/v1/statistics/panels/product_ranking?'.$range('year'), 1000, ['rows' => 10]],
    'panel: outstanding position' => ['GET', '/api/v1/statistics/panels/outstanding_position?'.$range('year'), 1000, ['rows' => 1]],
    'panel: collection trend' => ['GET', '/api/v1/statistics/panels/collection_trend?'.$range('year'), 1000, ['rows' => 12]],
    'insights' => ['GET', '/api/v1/insights?'.$range('year'), 1000, ['rows' => 0]],
    'forecast (revenue)' => ['GET', '/api/v1/analytics/forecast?'.$range('all').'&metric=revenue&horizon=3', 1000, ['rows' => 3]],
];

if ($options['filter'] !== '') {
    $cases = array_filter(
        $cases,
        static fn (string $label): bool => stripos($label, (string) $options['filter']) !== false,
        ARRAY_FILTER_USE_KEY,
    );

    if ($cases === []) {
        fwrite(STDERR, "No case matches --filter={$options['filter']}.\n");
        exit(1);
    }
}

// ── Running ──────────────────────────────────────────────────────────────────────────────────

/** Count the figures in a payload that came back available, at any depth. */
$availableFigures = static function (mixed $node) use (&$availableFigures): int {
    if (! is_array($node)) {
        return 0;
    }

    if (array_key_exists('state', $node) && is_string($node['state'])) {
        return $node['state'] === 'ok' ? 1 : 0;
    }

    $found = 0;

    foreach ($node as $child) {
        $found += $availableFigures($child);
    }

    return $found;
};

/** How many rows a payload carries, whatever shape it arrived in. */
$rowCount = static function (array $payload): int {
    foreach ([['data', 'rows'], ['data'], ['rows'], ['results']] as $path) {
        $node = $payload;

        foreach ($path as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                continue 2;
            }

            $node = $node[$key];
        }

        if (is_array($node)) {
            return array_is_list($node) ? count($node) : count(array_filter($node, 'is_array'));
        }
    }

    return 0;
};

$send = static function (string $method, string $url) use ($app, $kernel, $token): array {
    // What a worker does between requests. Without it the next request inherits this one's
    // resolved company context and reads faster than it ever would behind a web server.
    $app->forgetScopedInstances();
    Auth::forgetGuards();

    $request = Request::create($url, $method, server: [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    ]);

    $started = hrtime(true);
    $response = $kernel->handle($request);
    $elapsed = (hrtime(true) - $started) / 1e6;

    return [
        'ms' => $elapsed,
        'status' => $response->getStatusCode(),
        'body' => (string) $response->getContent(),
    ];
};

$runs = max(3, (int) $options['runs']);
$cold = (bool) $options['cold'];

printf(
    "%s · %s · %d runs · %s cache\n",
    $options['database'],
    'PHP '.PHP_VERSION.(extension_loaded('bcmath') ? ' +bcmath' : ' no bcmath').(extension_loaded('Zend OPcache') ? ' +opcache' : ' no opcache'),
    $runs,
    $cold ? 'cold (flushed before every run)' : 'warm',
);
printf("period: %s … %s\n\n", $period['all'][0], $period['all'][1]);
printf("%-30s %8s %8s %8s %8s %7s %6s  %s\n", 'case', 'p50', 'p95', 'max', 'target', 'queries', 'rows', '');
echo str_repeat('─', 100), "\n";

$results = [];
$over = [];
$empty = [];

foreach ($cases as $label => [$method, $url, $target, $expect]) {
    if ($cold) {
        Cache::flush();
    }

    $warm = $send($method, $url);

    if ($warm['status'] !== 200) {
        printf("%-30s %s\n", $label, 'HTTP '.$warm['status'].' — '.mb_substr(preg_replace('/\s+/', ' ', $warm['body']) ?? '', 0, 56));
        $empty[$label] = 'HTTP '.$warm['status'];

        continue;
    }

    $payload = json_decode($warm['body'], true) ?: [];
    $figures = $availableFigures($payload);
    $rows = $rowCount($payload);

    // The guard. A case that cannot show the product doing real work is not reported as a time.
    if (array_key_exists('ok', $expect) && $figures < $expect['ok']) {
        printf("%-30s %s\n", $label, "EMPTY — {$figures} figures available, expected at least {$expect['ok']}");
        $empty[$label] = "{$figures}/{$expect['ok']} figures";

        continue;
    }

    if (array_key_exists('rows', $expect) && $expect['rows'] > 0 && $rows < $expect['rows']) {
        printf("%-30s %s\n", $label, "EMPTY — {$rows} rows, expected at least {$expect['rows']}");
        $empty[$label] = "{$rows}/{$expect['rows']} rows";

        continue;
    }

    $times = [];
    $queries = [];

    for ($i = 0; $i < $runs; $i++) {
        if ($cold) {
            Cache::flush();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $send($method, $url);
        DB::disableQueryLog();

        if ($result['status'] !== 200) {
            printf("%-30s %s\n", $label, 'HTTP '.$result['status'].' on run '.($i + 1));
            $empty[$label] = 'HTTP '.$result['status'];

            continue 2;
        }

        $times[] = $result['ms'];
        $queries[] = count(DB::getQueryLog());
    }

    sort($times);
    $p = static fn (float $q): float => $times[max(0, (int) ceil($q * count($times)) - 1)];
    $p95 = $p(0.95);

    $results[$label] = [
        'p50' => round($p(0.5), 1),
        'p95' => round($p95, 1),
        'max' => round($times[count($times) - 1], 1),
        'target' => $target,
        'queries' => (int) round(array_sum($queries) / count($queries)),
        'rows' => $rows,
        'figures' => $figures,
        'met' => $p95 <= $target,
    ];

    if ($p95 > $target) {
        $over[] = $label;
    }

    printf(
        "%-30s %8.1f %8.1f %8.1f %8d %7d %6d  %s\n",
        $label,
        $results[$label]['p50'],
        $p95,
        $results[$label]['max'],
        $target,
        $results[$label]['queries'],
        $rows,
        $p95 > $target ? 'OVER' : '',
    );
}

echo str_repeat('─', 100), "\n";
printf("%d measured, %d over target, %d withheld or empty\n", count($results), count($over), count($empty));

foreach ($over as $label) {
    printf("  OVER  %s — p95 %.1f ms against %d ms\n", $label, $results[$label]['p95'], $results[$label]['target']);
}

foreach ($empty as $label => $why) {
    printf("  EMPTY %s — %s\n", $label, $why);
}

if ($options['json'] !== '') {
    file_put_contents((string) $options['json'], json_encode([
        'database' => $options['database'],
        'runs' => $runs,
        'cache' => $cold ? 'cold' : 'warm',
        'php' => PHP_VERSION,
        'bcmath' => extension_loaded('bcmath'),
        'opcache' => extension_loaded('Zend OPcache'),
        'period' => $period,
        'results' => $results,
        'empty' => $empty,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

    printf("\nWritten to %s\n", $options['json']);
}

exit($empty === [] ? 0 : 2);
