#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Capture analytics answers at benchmark volume, so the two conversion folds can be diffed.
 *
 * `SqlFoldEquivalenceTest` compares the SQL fold against the PHP fold figure by figure over
 * purpose-built fixtures. This captures the same comparison at production volume, where the
 * fixtures cannot reach: run it once with the rate calendar built, once with the calendar's
 * state row deleted and the fold ceiling lifted, and diff the two files.
 *
 *   php tools/bench/fold-answers.php sql.json
 *   psql -c 'delete from currency_rate_calendar_state'
 *   PREMIER_ANALYTICS_MAX_FOLD_ROWS=2000000 php tools/bench/fold-answers.php php.json
 *   diff sql.json php.json && echo 'identical'
 *
 * An identical diff is the evidence published in docs/v2.1/PERFORMANCE_BEFORE_AFTER.md §4 that
 * moving conversion into SQL did not move a figure.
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

$destination = $argv[1] ?? '';

if ($destination === '') {
    fwrite(STDERR, "Usage: php tools/bench/fold-answers.php <output.json>\n");
    exit(1);
}

config(['database.connections.pgsql.database' => getenv('PREMIER_BENCH_DATABASE') ?: 'premier_bench']);
DB::purge('pgsql');

foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$user = User::query()->findOrFail(1);
$token = $user->createToken('fold-answers-'.bin2hex(random_bytes(4)))->plainTextToken;
$kernel = $app->make(HttpKernel::class);

$span = DB::selectOne('select max(invoice_date) as last from invoices');

if ($span === null || $span->last === null) {
    fwrite(STDERR, "No invoices in this database. Load it with tools/bench/dataset.php first.\n");
    exit(1);
}

$last = new DateTimeImmutable((string) $span->last);
$start = $last->modify('-1 year')->modify('+1 day')->format('Y-m-d');
$end = $last->format('Y-m-d');
$range = "range=custom&start={$start}&end={$end}";

// The three widest money answers in the suite: the two that the fold ceiling used to refuse, and
// one carrying a ratio metric, which is recomputed from totals rather than averaged.
$urls = [
    'product' => "/api/v1/analytics/query?{$range}&metrics[]=revenue&metrics[]=qty_invoiced&dimensions[]=product&sort=revenue&direction=desc&limit=50&totals=1",
    'customer' => "/api/v1/analytics/query?{$range}&metrics[]=revenue&metrics[]=order_count&dimensions[]=customer&sort=revenue&direction=desc&limit=50&totals=1",
    'brand' => "/api/v1/analytics/query?{$range}&metrics[]=revenue&metrics[]=gross_profit&metrics[]=margin_percent&dimensions[]=brand&sort=revenue&direction=desc&limit=40",
];

$answers = [];

foreach ($urls as $name => $url) {
    $app->forgetScopedInstances();
    Auth::forgetGuards();

    $request = Request::create($url, 'GET');
    $request->headers->set('Accept', 'application/json');
    $request->headers->set('Authorization', 'Bearer '.$token);

    $response = $kernel->handle($request);

    if ($response->getStatusCode() !== 200) {
        fwrite(STDERR, "{$name}: HTTP ".$response->getStatusCode()."\n");
        exit(1);
    }

    $answers[$name] = json_decode((string) $response->getContent(), true);

    // The meta block carries the time the answer was generated, which differs between two runs
    // and is not a figure. Dropping it is what makes the two files diffable.
    unset($answers[$name]['meta']['generated_at'], $answers[$name]['data']['meta']['generated_at']);
}

file_put_contents($destination, json_encode($answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$groups = array_map(static fn (array $a): int => (int) ($a['data']['total_groups'] ?? 0), $answers);

echo "Wrote {$destination} — groups: ";
foreach ($groups as $name => $count) {
    echo "{$name}={$count} ";
}
echo "\n";
