<?php

declare(strict_types=1);

/**
 * What an AI answer costs the database — V3 §48, "AI tool queries".
 *
 * WHY THIS IS A SEPARATE SCRIPT
 * -----------------------------
 * `api.php` measures HTTP requests, and the AI's only answering endpoint is
 * `POST /api/v1/ai/chat/ask`, which calls a model. V2.1 §29 and V3 §58 both forbid incurring paid
 * AI charges without authorisation, so this benchmark must not call one — and a measurement of a
 * model round-trip would be a measurement of somebody's inference queue anyway, not of this
 * platform.
 *
 * What this platform contributes to an AI answer is the grounding: the tools the model is allowed
 * to call, each of which re-resolves the reader's permissions and company scope on the server and
 * then runs the same services the dashboard runs. That part is entirely local, it is where every
 * database query in an AI answer comes from, and it is what this script times.
 *
 * So: the figures below are the AI surface's share of an answer. The model's latency is not here
 * and is not this platform's to improve.
 *
 * WHAT A FAILURE LOOKS LIKE
 * -------------------------
 * A tool that refuses is reported as REFUSED and a tool that answers with nothing as EMPTY, for
 * the same reason every `api.php` case asserts something: a tool that returns "you may not see
 * this" answers in a millisecond, and reading that as a fast grounding path would be a fabricated
 * performance result.
 *
 *   php tools/bench/ai-tools.php --database=premier_bench
 *   php tools/bench/ai-tools.php --database=premier_bench --runs=5 --user=1
 */

$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$options = ['database' => 'premier_bench', 'runs' => 3, 'user' => 1, 'json' => ''];

foreach (array_slice($argv, 1) as $argument) {
    foreach ($options as $name => $default) {
        if (str_starts_with($argument, '--'.$name.'=')) {
            $options[$name] = is_int($default)
                ? (int) substr($argument, strlen($name) + 3)
                : substr($argument, strlen($name) + 3);
        }
    }
}

if (! str_contains((string) $options['database'], 'bench') && ! str_contains((string) $options['database'], 'perf')) {
    fwrite(STDERR, "Refusing to read {$options['database']}: name a benchmark database.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');

$runs = max(1, (int) $options['runs']);
$user = User::query()->findOrFail((int) $options['user']);
$companies = app(CompanyContext::class)->resolve($user);
$context = new ToolContext($user, $companies);

printf(
    "%s · PHP %s · %d run%s · %s, companies %s\n\n",
    $options['database'],
    PHP_VERSION,
    $runs,
    $runs === 1 ? '' : 's',
    $user->email,
    implode(', ', $companies->ids()),
);

/**
 * Arguments a model would plausibly send, chosen to make each tool do its real work.
 *
 * Deliberately not the defaults in every case: `query_metrics` with no dimension is a single
 * total, which is not the shape a question like "which customers are growing" produces, and
 * measuring the cheap shape of an expensive tool would understate it.
 */
$arguments = [
    'list_metrics' => [],
    'query_metrics' => [
        'metrics' => ['revenue', 'gross_profit'],
        'dimensions' => ['customer'],
        'range' => 'this_year',
        'sort' => 'revenue',
        'direction' => 'desc',
        'limit' => 25,
    ],
    'data_freshness' => [],
    'business_insights' => ['range' => 'this_year'],
    'list_reports' => [],
    'run_report' => ['report' => 'sales_by_product', 'range' => 'this_year', 'limit' => 25],
    'financial_audit' => ['range' => 'this_quarter'],
    'forecast' => ['metric' => 'revenue', 'range' => 'last_365_days', 'horizon' => 3],
    'subscription_intelligence' => ['view' => 'movement', 'range' => 'this_year'],
    'data_quality' => [],
    'concentration_analysis' => ['metric' => 'revenue', 'dimension' => 'product', 'range' => 'this_year'],
    'reorder_suggestions' => ['limit' => 25],
    'cash_flow_plan' => ['days' => 90],
    'simulate_scenario' => [
        'assumptions' => [
            ['lever' => 'selling_price', 'change_percent' => '5'],
            ['lever' => 'sales_volume', 'change_percent' => '-2'],
        ],
        'range' => 'this_quarter',
    ],
];

/**
 * How big a real answer is, per tool — the same discipline as `api.php`'s per-case assertion.
 *
 * A tool whose data is missing answers in a millisecond with an apology, and reading that as a
 * fast grounding path is the easiest way to publish a performance figure that means nothing. Two
 * of these are small on purpose: a freshness report is six fields whatever the volume, and a
 * metric catalogue search with no term is a list of ids. The rest must come back with rows.
 */
$answers = [
    'data_freshness' => 120,
    'list_metrics' => 400,
    'list_reports' => 400,
];

$results = [];

$queries = 0;
$dbMs = 0.0;

DB::listen(static function ($query) use (&$queries, &$dbMs): void {
    $queries++;
    $dbMs += $query->time;
});

printf("%-28s %9s %9s %9s %8s  %s\n", 'tool', 'p50', 'worst', 'db ms', 'queries', '');
echo str_repeat('─', 96)."\n";

foreach (app(ToolRegistry::class)->keys() as $key) {
    if (! array_key_exists($key, $arguments)) {
        printf("%-28s %9s %9s %9s %8s  %s\n", $key, '—', '—', '—', '—', 'NO ARGUMENTS DECLARED');

        continue;
    }

    // Each call goes through `invoke()`, not straight to the tool: that is the path a model's
    // call takes, and it is where the permission is re-read and the arguments are filtered down
    // to the schema. A fresh registry per call, because the per-answer call allowance is the
    // registry's own state and fourteen tools times four calls would spend it.
    //
    // One warm-up first, discarded: the first call fills the KPI cache, and a model's first tool
    // call in a conversation is not the one worth optimising.
    try {
        app(ToolRegistry::class)->invoke($key, $arguments[$key], $context);
    } catch (Throwable $e) {
        printf("%-28s %9s %9s %9s %8s  %s\n", $key, '—', '—', '—', '—', 'REFUSED: '.$e->getMessage());

        continue;
    }

    $times = [];
    $payload = null;

    for ($run = 0; $run < $runs; $run++) {
        // Zeroed per run, and counted by the one listener registered before this loop. Laravel
        // has no way to remove a query listener, so registering one per run would leave every
        // earlier run's listener firing too and multiply the counts by the run number.
        $queries = 0;
        $dbMs = 0.0;

        $start = hrtime(true);

        try {
            $payload = app(ToolRegistry::class)->invoke($key, $arguments[$key], $context);
        } catch (Throwable $e) {
            printf("%-28s %9s %9s %9s %8s  %s\n", $key, '—', '—', '—', '—', 'REFUSED: '.$e->getMessage());

            continue 2;
        }

        $times[] = (hrtime(true) - $start) / 1e6;
    }

    sort($times);
    $p50 = $times[(int) floor((count($times) - 1) / 2)];
    $worst = end($times);

    // `payload()` is what actually reaches the model, so it is what "did this answer anything"
    // has to be judged on. A tool that refuses throws, and was caught above.
    $array = $payload?->payload() ?? [];
    $size = strlen(json_encode($array, JSON_UNESCAPED_UNICODE));
    $floor = $answers[$key] ?? 200;
    $note = $size < $floor ? 'EMPTY ('.$size.' bytes, wanted '.$floor.')' : '';

    $results[$key] = [
        'p50' => round($p50, 1),
        'worst' => round($worst, 1),
        'db_ms' => round($dbMs, 1),
        'queries' => $queries,
        'bytes' => $size,
        'ok' => $size >= $floor,
    ];

    printf("%-28s %9.1f %9.1f %9.1f %8d  %s\n", $key, $p50, $worst, $dbMs, $queries, $note);
}

echo str_repeat('─', 96)."\n";

$measured = count($results);
$bad = count(array_filter($results, static fn (array $r): bool => ! $r['ok']));

printf("%d tools measured, %d refused or empty\n", $measured, $bad);

if ($measured === 0) {
    fwrite(STDERR, "Nothing was measured. A pass that measured nothing is not a pass.\n");
    exit(1);
}

if ($options['json'] !== '') {
    file_put_contents((string) $options['json'], json_encode([
        'database' => $options['database'],
        'runs' => $runs,
        'user' => $user->email,
        'companies' => $companies->ids(),
        'tools' => $results,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
    echo "\nWritten to {$options['json']}\n";
}

exit($bad > 0 ? 1 : 0);
