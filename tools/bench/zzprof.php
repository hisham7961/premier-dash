#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Measure the API: the business pages against the targets in §50 of the V2 brief, and the legal
 * centre against those `legal-cases.php` states beside each case.
 *
 * HOW IT MEASURES
 * ---------------
 * Each case is a real request through `Illuminate\Contracts\Http\Kernel`, in this process, with a
 * Sanctum bearer token — so route resolution, authentication, the permission middleware, the
 * form request, the query, the serialisation and the JSON encoding are all inside the figure.
 * Calling a controller method directly would leave most of that out.
 *
 * Between runs the scoped container bindings are forgotten, the auth guards are reset and the route
 * lets go of its controller, because behind a web server every request begins without any of them.
 * Otherwise the second request would reuse the first one's resolved company context and whatever its
 * services remembered, and read faster than it ever would in production.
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
 *   php tools/bench/api.php --database=premier_bench --part=legal
 *   php tools/bench/api.php --database=premier_bench --cold
 *   php tools/bench/api.php --database=premier_bench --runs=50 --filter=report
 *   php tools/bench/api.php --database=premier_bench --filter='cash flow,report: sales by product'
 *   php tools/bench/api.php --database=premier_bench --json=/tmp/warm.json
 *
 * `--part=business` asks what V2 and V3 asked, `--part=legal` the legal centre, and without it both
 * are asked, so that a slower business page stands beside the new figures and is not lost in them.
 * `--cold` flushes the whole cache before every single run, so each cold figure is a complete
 * rebuild rather than a first request that happened to find a partly warm cache. It empties the store
 * it is given: name one that nothing else uses.
 *
 * A case that makes a file sends what a person would, is timed to the answer, and is taken back: the
 * records it wrote are rolled back and the file goes with the folder this script made for it.
 *
 * `--filter` takes a comma-separated list of substrings; a case matching any of them is kept. With `=`
 * before it, it is the whole name of one case.
 * `--reverse` runs the kept cases back to front.
 *
 * EVERY CASE STATES ITS SCOPE
 * ---------------------------
 * `ResolveCompanyContext` used to treat a read that names companies as a choice and store it —
 * the owner ended that on 2026-12-19, and `PUT /api/v1/companies/selection` is now the only
 * writer — so until
 * this was fixed the harness measured its own residue: the four `scope:` cases below each
 * rewrote `user_preferences` mid-run, and the silent cases that followed were answered for
 * whatever the last of them had left behind — a different scope depending on the order the cases
 * ran in, and a different one again on the next pass. The published table was headed as four
 * companies over two connections while most of its rows were measured at something narrower.
 * A benchmark that depends on ambient state is not a measurement.
 *
 * So every case that does not name a scope of its own is given `companies=all`, which is the
 * scope the table is published at and which `remember()` deliberately never stores — `all` is a
 * report shape rather than a place to be. The four cases that do name a narrower scope keep it,
 * and the stored selection is cleared before the run and again after each of them, so no case
 * can be answered for the one before it. Every row then carries the scope it was measured at,
 * asked and resolved, into the results JSON: a published figure that does not say what it was
 * measured over cannot be compared with the next pass.
 *
 * A NOTE ON `p95`
 * --------------
 * The column headed p95 is the nearest-rank 95th percentile, which for any `--runs` below 20 is
 * the slowest run observed. Read it as the worst case seen, not as a tail estimate: at 15 runs it
 * is one sample, and a run that collides with other work on the machine lands in it. p50 is the
 * figure to compare between two passes; p95 is the figure to compare against a target, because a
 * target the slowest run clears is a target the endpoint clears.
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
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

// ── Options ──────────────────────────────────────────────────────────────────────────────────

$options = [
    'database' => 'premier_bench',
    // The fewest it takes, so that a pass over a small database is over in about a minute. A published one asks for 15.
    'runs' => 3,
    // 0 is the first owner who can sign in.
    'user' => 0,
    // `business` is what V2 and V3 measured, `legal` what `legal-cases.php` asks, `all` both.
    'part' => 'all',
    'filter' => '',
    'json' => '',
    'cold' => false,
    'queries' => false,
    /*
     * Run the case list back to front. For `tools/bench/scope-selfcheck.sh`, which measures the
     * same cases in both orders and compares the scope each was answered at: `--filter` keeps the
     * declared order whatever order its own list is written in, so without this there is no way
     * to ask the harness the question the self-check exists to ask.
     */
    'reverse' => false,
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

if (! in_array($options['part'], ['all', 'business', 'legal'], true)) {
    fwrite(STDERR, "--part is business, legal or all.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $options['database']]);
DB::purge('pgsql');

$patience = require __DIR__.'/quiet.php';

/* perf: a sampling profile without an extension. A child sends SIGUSR1 every 4 ms; each sample carries the time since the last. */
$GLOBALS['PF'] = ['on' => false, 'last' => 0, 'inc' => [], 'self' => [], 'leaf' => [], 'sql' => [], 'sqlms' => 0.0, 'path' => []];
if (getenv('PROF')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGUSR1, static function (): void {
        $pf = &$GLOBALS['PF'];
        if (! $pf['on']) { return; }
        $now = hrtime(true); $w = ($now - $pf['last']) / 1e6; $pf['last'] = $now;
        $t = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 160);
        $seen = []; $own = null; $line = 0;
        foreach ($t as $i => $f) {
            if ($i === 0) { $line = $f['line'] ?? 0; continue; }
            $n = ($f['class'] ?? '').'::'.$f['function'];
            if ($i === 1) { $pf['leaf'][$n] = ($pf['leaf'][$n] ?? 0) + $w; }
            if (str_starts_with($n, 'App\\')) {
                $n = preg_replace('/\{closure.*/', '{closure}', substr($n, 4));
                if ($own === null) { $own = $n; $pf['self'][$n.':'.$line] = ($pf['self'][$n.':'.$line] ?? 0) + $w; }
                if (! isset($seen[$n])) { $seen[$n] = true; $pf['inc'][$n] = ($pf['inc'][$n] ?? 0) + $w; }
            }
            $line = $f['line'] ?? 0;
        }
    });
    DB::listen(static function ($q): void {
        $pf = &$GLOBALS['PF'];
        if (! $pf['on']) { return; }
        $k = preg_replace(['/\s+/', '/(\?|\$\d+|\'[^\']*\'|\b\d+\b)(\s*,\s*(\?|\'[^\']*\'|\d+\b))+/', '/\b\d{1,12}\b/'], [' ', '?,..', 'N'], $q->sql);
        $who = '';
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $f) { if (str_starts_with($f['class'] ?? '', 'App\\')) { $who = substr(preg_replace('/\{closure.*/', '{closure}', $f['class'].'::'.$f['function']), 4); break; } }
        $pf['sql'][$k] ??= ['n' => 0, 'ms' => 0.0, 'max' => 0.0, 'who' => [], 'ex' => null, 'dup' => []];
        $e = &$pf['sql'][$k]; $e['n']++; $e['ms'] += $q->time; $e['who'][$who] = ($e['who'][$who] ?? 0) + 1; $pf['sqlms'] += $q->time;
        $h = md5($q->sql.json_encode($q->bindings)); $e['dup'][$h] = ($e['dup'][$h] ?? 0) + 1;
        if ($q->time > $e['max']) { $e['max'] = $q->time; $e['ex'] = [$q->sql, $q->bindings]; }
    });
    $GLOBALS['PFC'] = proc_open(['python3', '-c', "import os,time,signal\nwhile True:\n  time.sleep(0.004)\n  os.kill(".getmypid().",signal.SIGUSR1)"], [2 => ['file', '/dev/null', 'w']], $pp);
    register_shutdown_function(static fn () => proc_terminate($GLOBALS['PFC'], 9));
}
$GLOBALS['PFD'] = static function (string $label, float $ms) : void {
    $pf = &$GLOBALS['PF']; $n = 0; foreach ($pf['sql'] as $e) { $n += $e['n']; }
    $dup = 0; foreach ($pf['sql'] as $e) { $dup += array_sum($e['dup']) - count($e['dup']); }
    $o = sprintf("==== %s wall %.0f ms, sql %.0f ms in %d statements (%d of them asked before with the same values), peak %d MB\n", $label, $ms, $pf['sqlms'], $n, $dup, memory_get_peak_usage() >> 20);
    foreach (['inc' => 70, 'self' => 30, 'leaf' => 25] as $w => $m) { arsort($pf[$w]); $o .= "-- $w\n"; foreach (array_slice($pf[$w], 0, $m, true) as $k => $v) { $o .= sprintf("%7.0f %s\n", $v, $k); } }
    uasort($pf['sql'], static fn ($a, $b) => $b['ms'] <=> $a['ms']); $o .= "-- sql by time\n";
    foreach (array_slice($pf['sql'], 0, 40, true) as $k => $e) { arsort($e['who']); $o .= sprintf("%7.0f ms %4d x (%d dup) max %.0f  %s\n        %s\n", $e['ms'], $e['n'], array_sum($e['dup']) - count($e['dup']), $e['max'], implode(' ', array_map(static fn ($a, $b) => $a.'='.$b, array_keys(array_slice($e['who'], 0, 3, true)), array_slice($e['who'], 0, 3, true))), mb_substr($k, 0, 330)); }
    $f = getenv('PROF').'/'.trim(preg_replace('/[^a-z0-9]+/i', '-', $label), '-'); file_put_contents($f.'.txt', $o);
    $ex = ''; foreach (array_slice($pf['sql'], 0, 12, true) as $e) { $ex .= sprintf("-- %.0f ms\n", $e['max']).DB::connection()->getQueryGrammar()->substituteBindingsIntoRawSql($e['ex'][0], $e['ex'][1]).";\n\n"; } file_put_contents($f.'.sql', $ex);
    $pf = ['on' => false, 'last' => 0, 'inc' => [], 'self' => [], 'leaf' => [], 'sql' => [], 'sqlms' => 0.0, 'path' => []];
};


// A case that makes a file writes it here and nowhere else, and nothing of it is left behind.
$files = sys_get_temp_dir().'/premier-bench-'.bin2hex(random_bytes(4));
mkdir($files, 0700);
config(['filesystems.disks.bench' => ['driver' => 'local', 'root' => $files, 'throw' => true], 'premier.exports.disk' => 'bench']);
register_shutdown_function(static fn () => Illuminate\Support\Facades\File::deleteDirectory($files));

// Every limiter this script's cases pass through, made unlimited. Named explicitly rather than
// reached for by reflection, so adding a limiter to a route shows up here as a 429 and not as a
// silently relaxed limit.
foreach (['api', 'analytics', 'search', 'exports', 'ai', 'sync'] as $limiter) {
    RateLimiter::for($limiter, static fn (): Limit => Limit::none());
}

$user = $options['user'] > 0
    ? User::query()->findOrFail($options['user'])
    : User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->firstOrFail();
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

// `AnalyticsRequest` refuses a range longer than five years, so "all" is the whole dataset or
// five years of it, whichever is shorter. Clamping here rather than widening the product's limit:
// the limit is deliberate, and a benchmark that needed it raised would be measuring a case no
// client can ask for.
$earliest = $last->modify('-5 years')->modify('+1 day');
$opening = $first < $earliest ? $earliest : $first;

$period = [
    'month' => [$last->modify('first day of this month')->format('Y-m-d'), $last->format('Y-m-d')],
    'quarter' => [$last->modify('-2 months')->modify('first day of this month')->format('Y-m-d'), $last->format('Y-m-d')],
    'year' => [$last->modify('-1 year')->modify('+1 day')->format('Y-m-d'), $last->format('Y-m-d')],
    'all' => [$opening->format('Y-m-d'), $last->format('Y-m-d')],
];

$range = static fn (string $key): string => 'range=custom&start='.$period[$key][0].'&end='.$period[$key][1];

// ── The records under test ───────────────────────────────────────────────────────────────────
//
// A drilldown case needs a record to drill into, and hard-coding `1` measures whichever row the
// generator happened to write first — usually the cheapest one, with no items and no payments.
// These pick a record with work behind it: a customer with many invoices, an invoice with many
// lines, a product with many movements.
//
// `companies` is the §4 scope parameter: `?companies=1,3` names companies, `?companies=all`
// asks for every authorised one. The ids differ between a fresh dataset and a copied second
// connection, so they are read too — a benchmark that hard-codes company 3 silently stops
// measuring the cross-connection case the day the offset changes.

/** The id of the row with the most of something, or null when the table is empty. */
$busiest = static function (string $sql): ?int {
    $row = DB::selectOne($sql);

    return $row === null ? null : (int) ((array) $row)['id'];
};

/**
 * The counterparty identity with the most of something, as the record route spells it.
 *
 * A customer or supplier is not addressed by a row id and never was: the surface folds a
 * business's branches into one counterparty, so the route takes the identity. Since the
 * cross-connection fix that identity is the pair `(odoo_connection_id, commercial partner)`,
 * rendered `"<connectionId>:<odooId>"` — two Odoo accounts both number their partners from 1,
 * so the bare number does not say which business it means and the route refuses it.
 *
 * This harness used to pass `invoices.partner_id`, a local primary key, which the route could
 * never have resolved. It reported the two profile cases as EMPTY rather than as a failure,
 * which is why nobody noticed: a benchmark that measures a 404 is measuring nothing.
 */
$busiestIdentity = static function (string $table): ?string {
    // Resolved through the partner mirror rather than off the document, because
    // `purchase.order` carries no commercial-partner column of its own — which is the whole
    // reason `PartnerIdentity::contacts()` exists. Joining the mirror on the pair gets the
    // commercial parent for either table, and joining on the pair rather than on `odoo_id`
    // alone is the same correctness this benchmark now exists to measure.
    $row = DB::selectOne(<<<SQL
        select d.odoo_connection_id,
               coalesce(p.commercial_partner_odoo_id, p.odoo_id) as identity
        from {$table} d
        join partners p
          on p.odoo_connection_id = d.odoo_connection_id
         and p.odoo_id = d.partner_odoo_id
        where d.partner_odoo_id is not null
          and d.removed_at is null
        group by d.odoo_connection_id, coalesce(p.commercial_partner_odoo_id, p.odoo_id)
        order by count(*) desc, d.odoo_connection_id, identity
        limit 1
        SQL);

    if ($row === null) {
        return null;
    }

    $row = (array) $row;

    return $row['odoo_connection_id'].':'.$row['identity'];
};

$customerId = $busiestIdentity('invoices');

$invoiceId = $busiest(<<<'SQL'
    select i.invoice_id as id
    from invoice_items i
    group by i.invoice_id
    order by count(*) desc, i.invoice_id
    limit 1
    SQL);

$orderId = $busiest(<<<'SQL'
    select sales_order_id as id
    from sales_order_items
    group by sales_order_id
    order by count(*) desc, sales_order_id
    limit 1
    SQL);

$productId = $busiest(<<<'SQL'
    select product_id as id
    from invoice_items
    where product_id is not null
    group by product_id
    order by count(*) desc, product_id
    limit 1
    SQL);

$supplierId = $busiestIdentity('purchase_orders');

$purchaseId = $busiest(<<<'SQL'
    select purchase_order_id as id
    from purchase_order_items
    group by purchase_order_id
    order by count(*) desc, purchase_order_id
    limit 1
    SQL);

$dashboardId = $busiest('select id from dashboards order by id limit 1');

/** @var list<int> $companyIds  Every company in the database, in id order. */
$companyIds = array_map(
    static fn (object $row): int => (int) $row->id,
    DB::select('select id from companies where is_active order by id'),
);

/** @var list<int> $connectionIds */
$connectionIds = array_map(
    static fn (object $row): int => (int) $row->id,
    DB::select('select id from odoo_connections order by id'),
);

// The first company of the first connection, and the first of the second. §48's cross-connection
// cases ask for both at once, which is the combined scope V3 §7 requires to be explicit.
$firstCompany = $companyIds[0] ?? 1;
$otherConnection = null;
/** @var list<int> $oneAccount  Every company of the first connection. */
$oneAccount = [];

foreach (DB::select('select id, odoo_connection_id from companies where is_active order by id') as $row) {
    if ((int) $row->odoo_connection_id === $connectionIds[0]) {
        $oneAccount[] = (int) $row->id;
    } else {
        $otherConnection ??= (int) $row->id;
    }
}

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
    // Two of three: this data holds pieces, kilograms and hours, which are not added into one quantity.
    'inventory' => ['GET', '/api/v1/inventory?'.$range('month'), 500, ['ok' => 2]],

    // §50: "Common analytical query: p95 under 1 second."
    'query: revenue by month' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=order_count&grain=month&totals=1', 1000, ['rows' => 12]],
    'query: revenue by customer' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=order_count&dimensions[]=customer&sort=revenue&direction=desc&limit=50&totals=1', 1000, ['rows' => 50]],
    'query: revenue by product' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=qty_invoiced&dimensions[]=product&sort=revenue&direction=desc&limit=50&totals=1', 1000, ['rows' => 50]],
    'query: margin by brand' => ['GET', '/api/v1/analytics/query?'.$range('year').'&metrics[]=revenue&metrics[]=gross_profit&metrics[]=margin_percent&dimensions[]=brand&sort=revenue&direction=desc&limit=40', 1000, ['rows' => 20]],
    // Of one account: over two of the published size it has more products in months than one answer holds,
    // so it is refused in a sentence, and what a refusal costs is not what the question costs.
    'query: product × month' => ['GET', '/api/v1/analytics/query?'.$range('quarter').'&metrics[]=revenue&dimensions[]=product&grain=month&sort=revenue&direction=desc&limit=100&companies='.implode(',', $oneAccount), 1000, ['rows' => 100]],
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
    // Held to the same bar as the list above it, because it answers the same question one
    // level up: not what sits on a shelf, but where an item is and how much of it is left.
    // It costs more — two aggregates rather than one list — and was measured at p50 221 ms,
    // p95 230 ms, eight queries flat regardless of page size, on the 80,000-quant fixture.
    'stock by item' => ['GET', '/api/v1/inventory/by-item?per_page=25', 700, ['rows' => 25]],

    // The analytical workspaces.
    'statistics (catalogue)' => ['GET', '/api/v1/statistics?'.$range('year'), 1000, ['rows' => 3]],
    'panel: revenue over time' => ['GET', '/api/v1/statistics/panels/company_trend?'.$range('year'), 1000, ['rows' => 12]],
    'panel: customer ranking' => ['GET', '/api/v1/statistics/panels/customer_ranking?'.$range('year'), 1000, ['rows' => 10]],
    'panel: product ranking' => ['GET', '/api/v1/statistics/panels/product_ranking?'.$range('year'), 1000, ['rows' => 10]],
    'panel: outstanding position' => ['GET', '/api/v1/statistics/panels/outstanding_position?'.$range('year'), 1000, ['rows' => 1]],
    'panel: collection trend' => ['GET', '/api/v1/statistics/panels/collection_trend?'.$range('year'), 1000, ['rows' => 12]],
    'insights' => ['GET', '/api/v1/insights?'.$range('year'), 1000, ['rows' => 0]],
    'forecast (revenue)' => ['GET', '/api/v1/analytics/forecast?'.$range('all').'&metric=revenue&horizon=3', 1000, ['rows' => 3]],

    /*
     * ── V3 §48 ──────────────────────────────────────────────────────────────────────────────
     *
     * Everything above measures surfaces that existed in V2. §48 names thirteen more, and these
     * are the twelve of them that a development container can reach:
     *
     *   company switching                    scope: … cases below
     *   concurrent connection synchronisation  NOT MEASURABLE — needs two live Odoo accounts,
     *                                          and §53 forbids connecting to the owner's from
     *                                          here. `docs/v3/PERFORMANCE_RESULTS.md` says so.
     *   large historical queries              query: all history by month (above)
     *   customer profiles                     customer profile
     *   invoice drilldowns                    invoice drilldown
     *   product analytics                     product profile, abc: …
     *   expense analytics                     ledger: entry lines
     *   subscription analytics                subscriptions: …
     *   forecasting                           forecast (revenue) (above), stockout scan
     *   Smart Reorder                         reorder …
     *   cash flow forecasting                 cash flow …
     *   Dashboard Builder                     dashboard builder (render)
     *   AI tool queries                       ai: … — the GROUNDING path only. A real model call
     *                                          costs money, and V2.1 §29 forbids paid AI calls
     *                                          without authorisation, so what is measured is the
     *                                          work the tools do before a provider is reached.
     */

    // §29's ABC classification. The limit is deliberately high: classifying is a cumulative pass
    // over the whole ranking, so a limit of 20 would measure the page and not the classification.
    'abc: revenue by product' => ['GET', '/api/v1/analytics/abc?'.$range('year').'&metric=revenue&dimension=product&limit=500', 1000, ['rows' => 3]],
    'abc: revenue by customer' => ['GET', '/api/v1/analytics/abc?'.$range('year').'&metric=revenue&dimension=customer&limit=500', 1000, ['rows' => 3]],
    'abc: margin by product' => ['GET', '/api/v1/analytics/abc?'.$range('year').'&metric=gross_profit&dimension=product&limit=500', 1000, ['rows' => 3]],

    // §33's Smart Reorder. Three shapes, because they read different amounts: the ungrouped list
    // is one pass, the supplier grouping folds lead times in, and `actionable_only` filters after
    // the whole calculation rather than before it.
    'reorder' => ['GET', '/api/v1/analytics/reorder', 1500, ['rows' => 1]],
    'reorder (by supplier)' => ['GET', '/api/v1/analytics/reorder?group_by=supplier', 1500, ['rows' => 1]],
    'reorder (actionable only)' => ['GET', '/api/v1/analytics/reorder?actionable_only=1', 1500, ['rows' => 0]],
    'reorder decisions' => ['GET', '/api/v1/analytics/reorder/decisions?per_page=25', 700, ['rows' => 0]],

    // §35's cash flow. Each horizon is a separate case because the grain changes with it, and the
    // 180-day statement buckets by week where the 30-day one buckets by day.
    'cash flow (30 days)' => ['GET', '/api/v1/analytics/cash-flow?horizon=30', 1500, ['rows' => 1]],
    'cash flow (90 days)' => ['GET', '/api/v1/analytics/cash-flow?horizon=90', 1500, ['rows' => 1]],
    'cash flow (180 days)' => ['GET', '/api/v1/analytics/cash-flow?horizon=180', 1500, ['rows' => 1]],
    'cash flow assumptions' => ['GET', '/api/v1/analytics/cash-flow/assumptions', 700, ['rows' => 0]],

    // §36's what-if. One lever and three, because the engine re-derives the whole chain per lever.
    // §36 refuses a price change with no volume assumption beside it, rather than supposing that
    // customers buy the same amount at a different price. The pairing is the product's rule, so
    // the case follows it: one lever here means one lever that moves.
    'what-if (one lever)' => ['GET', '/api/v1/analytics/what-if?'.$range('year')
        .'&assumptions[0][lever]=selling_price&assumptions[0][change_percent]=5'
        .'&assumptions[1][lever]=sales_volume&assumptions[1][change_percent]=0', 1500, ['rows' => 1]],
    'what-if (three levers)' => ['GET', '/api/v1/analytics/what-if?'.$range('year')
        .'&assumptions[0][lever]=selling_price&assumptions[0][change_percent]=5'
        .'&assumptions[1][lever]=purchase_cost&assumptions[1][change_percent]=-3'
        .'&assumptions[2][lever]=sales_volume&assumptions[2][change_percent]=10', 1500, ['rows' => 1]],
    'what-if levers' => ['GET', '/api/v1/analytics/what-if/levers', 500, ['rows' => 1]],

    // §17's subscription intelligence, over the observation history the generator writes.
    'subscriptions: movement' => ['GET', '/api/v1/analytics/subscriptions/movement?months=12', 1500, ['rows' => 1]],
    'subscriptions: series' => ['GET', '/api/v1/analytics/subscriptions/series?grain=month&months=24', 1500, ['rows' => 1]],
    'subscriptions: cohorts' => ['GET', '/api/v1/analytics/subscriptions/cohorts?months=12', 1500, ['rows' => 1]],
    'subscriptions: renewals' => ['GET', '/api/v1/analytics/subscriptions/renewals?days=90', 1000, ['rows' => 1]],
    'subscriptions: coverage' => ['GET', '/api/v1/analytics/subscriptions/coverage', 500, ['rows' => 1]],

    // §21's expense side. The ledger is the widest table in the database and the only screen that
    // pages through it row by row.
    'ledger: entry lines' => ['GET', '/api/v1/ledger/entry-lines?'.$range('year').'&per_page=50', 1500, ['rows' => 50]],
    'ledger: entry lines p40' => ['GET', '/api/v1/ledger/entry-lines?'.$range('year').'&per_page=50&page=40', 1500, ['rows' => 50]],

    // §30's Data Quality Centre, which sweeps every mirror table for incomplete records.
    'data quality' => ['GET', '/api/v1/admin/data-quality', 2000, ['rows' => 1]],

    // §38's Dashboard Builder. The render is the case that matters: one request fans out into
    // every widget's own query, which is exactly the shape that goes wrong at volume.
    'dashboard builder (catalogue)' => ['GET', '/api/v1/dashboards/catalogue', 500, ['rows' => 1]],
    'dashboard builder (list)' => ['GET', '/api/v1/dashboards', 500, ['rows' => 1]],

    // §41's AI, up to but not including a provider call. `capabilities` is what the client asks
    // before offering the Ask panel at all, and `status` is polled while a run is in flight.
    'ai: capabilities' => ['GET', '/api/v1/ai/capabilities', 500, ['rows' => 1]],
    'ai: status' => ['GET', '/api/v1/ai/status', 500, ['rows' => 1]],

    // §20 and §51's drilldowns, and the purchase side that V2 never measured.
    'purchase orders' => ['GET', '/api/v1/purchase-orders?per_page=25', 700, ['rows' => 25]],
    'purchase orders (p40)' => ['GET', '/api/v1/purchase-orders?per_page=25&page=40', 700, ['rows' => 25]],
    'suppliers' => ['GET', '/api/v1/suppliers?'.$range('year').'&per_page=25', 700, ['rows' => 25]],
    'customer segments' => ['GET', '/api/v1/customers/segments?'.$range('year'), 1000, ['rows' => 1]],
    'customer payment behaviour' => ['GET', '/api/v1/customers/payment-behaviour?'.$range('year').'&per_page=25', 1000, ['rows' => 20]],
];

// The drilldowns and the scope cases, added only when there is something to drill into. A case
// against a missing record would report a 404 in 4 ms as a pass.

if ($customerId !== null) {
    $cases['customer profile'] = ['GET', '/api/v1/customers/'.$customerId.'?'.$range('year'), 1000, ['ok' => 1]];
}

if ($invoiceId !== null) {
    $cases['invoice drilldown'] = ['GET', '/api/v1/invoices/'.$invoiceId, 700, ['rows' => 1]];
}

if ($orderId !== null) {
    $cases['order drilldown'] = ['GET', '/api/v1/orders/'.$orderId, 700, ['rows' => 1]];
}

if ($productId !== null) {
    $cases['product profile'] = ['GET', '/api/v1/products/'.$productId.'?'.$range('year'), 1000, ['ok' => 1]];
}

if ($supplierId !== null) {
    $cases['supplier profile'] = ['GET', '/api/v1/suppliers/'.$supplierId.'?'.$range('year'), 1000, ['ok' => 1]];
}

if ($purchaseId !== null) {
    $cases['purchase order drilldown'] = ['GET', '/api/v1/purchase-orders/'.$purchaseId, 700, ['rows' => 1]];
}

if ($dashboardId !== null) {
    $cases['dashboard builder (render)'] = ['GET', '/api/v1/dashboards/'.$dashboardId.'/render?'.$range('year'), 1500, ['rows' => 1]];
}

/*
 * §48: "Benchmark V3 with multiple Odoo connections and companies."
 *
 * Four cases, in widening scope: one company, every company of the first connection, one company
 * of the SECOND connection — whose Odoo ids are the first's, so a predicate that keys on
 * `odoo_id` without its connection returns the wrong rows here and nowhere else — and all four at
 * once, which is the combined scope §7 requires a caller to ask for explicitly.
 *
 * The isolation itself is asserted by `tests/Feature/Access`, not here. What this measures is
 * what the isolation COSTS: the difference between these four is the price of carrying
 * `odoo_connection_id` and `company_id` through every join.
 */
$cases['scope: one company'] = ['GET', '/api/v1/dashboard?'.$range('year').'&companies='.$firstCompany, 500, ['ok' => 6]];

if ($otherConnection !== null) {
    $cases['scope: other connection'] = ['GET', '/api/v1/dashboard?'.$range('year').'&companies='.$otherConnection, 500, ['ok' => 6]];
    $cases['scope: both connections'] = ['GET', '/api/v1/dashboard?'.$range('year').'&companies='.$firstCompany.','.$otherConnection, 500, ['ok' => 6]];
}

$cases['scope: every company'] = ['GET', '/api/v1/dashboard?'.$range('year').'&companies=all', 500, ['ok' => 6]];
$cases['scope: every company (query)'] = ['GET', '/api/v1/analytics/query?'.$range('year').'&companies=all&metrics[]=revenue&dimensions[]=customer&sort=revenue&direction=desc&limit=50&totals=1', 1000, ['rows' => 50]];
$cases['scope: every company (ledger)'] = ['GET', '/api/v1/ledger/entry-lines?'.$range('year').'&companies=all&per_page=50', 1500, ['rows' => 50]];

// ── The legal centre ─────────────────────────────────────────────────────────────────────────

$nothingThere = [];

if ($options['part'] === 'legal') {
    $cases = [];
}

if ($options['part'] !== 'business') {
    ['cases' => $legal, 'missing' => $nothingThere] = (require __DIR__.'/legal-cases.php')($period);
    $cases += $legal;
}

/*
 * Every case states its scope.
 *
 * A case that names no `companies` is answered for the reader's *stored* selection, which the
 * `scope:` cases above used to rewrite as they ran — so the silent cases measured whatever the
 * previous case, or the previous pass, happened to leave in `user_preferences`. They no longer
 * rewrite it: the owner decided on 2026-12-19 that a read never stores a selection, and
 * `PUT /api/v1/companies/selection` is the only writer. The pinning below stays, because it is
 * what keeps a run independent of whatever a person or an earlier branch left in the row. `companies=all` is the
 * scope this table is published at, and it is the one scope `ScopeSelection::remember()` never
 * stores, so a case asking for it neither inherits a selection nor leaves one.
 *
 * The cases that deliberately measure a narrower scope say so in their own URL and are left
 * exactly as they are; `$scopeAsked` records what each case asked for so the results JSON can
 * carry it.
 *
 * @var array<string, string> $scopeAsked  case label → the scope it asked for
 */
$scopeAsked = [];

foreach ($cases as $label => $case) {
    $url = $case[1];

    if (isset($case[4])) {
        $scopeAsked[$label] = $case[4]['companies'];

        continue;
    }

    if (preg_match('/[?&]companies=([^&]*)/', $url, $named) === 1) {
        $scopeAsked[$label] = urldecode($named[1]);

        continue;
    }

    $cases[$label][1] = $url.(str_contains($url, '?') ? '&' : '?').'companies=all';
    $scopeAsked[$label] = 'all';
}

if ($options['filter'] !== '') {
    // Comma-separated, so one pass can measure a named handful of cases rather than a prefix.
    $wanted = array_filter(array_map('trim', explode(',', (string) $options['filter'])), 'strlen');

    $cases = array_filter(
        $cases,
        static function (string $label) use ($wanted): bool {
            foreach ($wanted as $needle) {
                if ($needle[0] === '=' ? $label === substr($needle, 1) : stripos($label, $needle) !== false) {
                    return true;
                }
            }

            return false;
        },
        ARRAY_FILTER_USE_KEY,
    );

    if ($cases === []) {
        fwrite(STDERR, "No case matches --filter={$options['filter']}.\n");
        exit(1);
    }

    $nothingThere = [];
}

if ($options['reverse']) {
    $cases = array_reverse($cases, preserve_keys: true);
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

/** How many there are at one named place in a payload: of a list its length, of a number the number. */
$countAt = static function (array $payload, string $path): int {
    $found = Illuminate\Support\Arr::get($payload, $path);

    return is_array($found) ? count($found) : (int) $found;
};

/**
 * Forget whatever company selection the benchmark user has stored.
 *
 * `ResolveCompanyContext` stores a selection whenever a request names companies, so the `scope:`
 * cases leave one behind. Clearing it between cases is what makes the order of the case list
 * irrelevant, which is the difference between a measurement and a reading of the last pass.
 */
$forgetStoredScope = static function () use ($user): void {
    DB::table('user_preferences')
        ->where('user_id', $user->id)
        ->where('key', App\Domain\Access\ScopeSelection::PREFERENCE_KEY)
        ->delete();
};

/** The scope the server says it answered at, when the payload says — `meta.company_scope`. */
$resolvedScope = static function (array $payload): ?array {
    $scope = $payload['meta']['company_scope'] ?? null;

    if (! is_array($scope)) {
        return null;
    }

    $ids = array_values(array_map(intval(...), array_filter($scope, 'is_numeric')));
    sort($ids);

    return $ids;
};

// The process of the database that answers this script, where it runs on this machine.
$answering = (int) DB::selectOne('select pg_backend_pid() as pid')->pid;
$answering = @file_get_contents("/proc/{$answering}/comm") === "postgres\n" ? $answering : null;

/**
 * How long this process, the programs it started and the one that answers it in the database have worked so
 * far, in milliseconds.
 *
 * A request that waits behind somebody else's work takes longer and works no longer. On a machine others
 * use, this is what two releases can be compared by. Null where the database runs somewhere else. A query
 * the database divides among several processes is counted in part, and so is the browser that prints a PDF:
 * most of its work is done in processes of its own, which nobody waits for.
 */
$worked = static function () use ($answering): ?float {
    $there = $answering === null ? false : @file_get_contents("/proc/{$answering}/schedstat");

    if ($there === false) {
        return null;
    }

    $worked = (int) $there / 1e6;

    // This process, and the programs it started that have ended.
    foreach ([0, 1] as $whose) {
        $here = getrusage($whose);
        $worked += ($here['ru_utime.tv_sec'] + $here['ru_stime.tv_sec']) * 1000 + ($here['ru_utime.tv_usec'] + $here['ru_stime.tv_usec']) / 1000;
    }

    return $worked;
};

$send = static function (string $method, string $url, ?array $body = null) use ($app, $kernel, $token, $worked, $patience): array {
    // What a worker does between requests. Without it the next request inherits this one's
    // resolved company context and reads faster than it ever would behind a web server.
    $app->forgetScopedInstances();
    Auth::forgetGuards();

    $request = Request::create($url, $method, server: [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    ], content: $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));

    // What a request writes is taken back, so that every run of a case finds the same database.
    if ($body !== null) {
        DB::beginTransaction();
    }

    $before = $worked();
    $started = hrtime(true);
    $GLOBALS['PF']['on'] = (bool) getenv('PROF'); $GLOBALS['PF']['last'] = hrtime(true);
    $response = $kernel->handle($request);
    $GLOBALS['PF']['on'] = false;
    $elapsed = (hrtime(true) - $started) / 1e6;
    $after = $worked();
    // A route keeps its controller, and a controller keeps the companies it was made for: the next
    // case at the same address would be answered for the companies of this one.
    $request->route()?->flushController();
    $broke = $response->exception ?? null;

    if ($body !== null) {
        DB::rollBack(0);
    }

    return [
        'ms' => $elapsed,
        'work' => $before === null || $after === null ? null : $after - $before,
        'status' => $response->getStatusCode(),
        // 57014 is a statement that was ended for running longer than quiet.php allows.
        'wrong' => $broke instanceof QueryException && (string) $broke->getCode() === '57014'
            ? "no answer: a statement was ended after {$patience} s"
            : 'HTTP '.$response->getStatusCode(),
        'body' => (string) $response->getContent(),
    ];
};

$runs = max(getenv('PROF') || getenv('ONCE') ? 1 : 3, (int) $options['runs']);
$cold = (bool) $options['cold'];

printf(
    "%s · %s · %d runs · %s cache\n",
    $options['database'],
    'PHP '.PHP_VERSION.(extension_loaded('bcmath') ? ' +bcmath' : ' no bcmath').(extension_loaded('Zend OPcache') ? ' +opcache' : ' no opcache'),
    $runs,
    $cold ? 'cold (flushed before every run)' : 'warm',
);
printf("period: %s … %s\n\n", $period['all'][0], $period['all'][1]);
printf("%-46s %8s %8s %8s %8s %8s %7s %6s  %s\n", 'case', 'p50', 'p95', 'max', 'work', 'target', 'queries', 'rows', '');
echo str_repeat('─', 119), "\n";

$busyAtFirst = sys_getloadavg()[0] ?? null;

$results = [];
$over = [];
$empty = [];
$failed = [];

// Nothing from a previous pass. Without this the first silent case of this run is answered at
// whichever scope the last case of the last run stored, and the first figure in the table is
// measured over a scope nobody chose.
$forgetStoredScope();

foreach ($cases as $label => $case) {
    [$method, $url, $target, $expect] = $case;
    $body = $case[4] ?? null;

    if ($cold) {
        Cache::flush();
    }

    // Each case begins from no stored selection, so a case that names a narrow scope cannot
    // answer the next one, whatever order the list is in. Since 2026-12-19 no case can leave one
    // either — a read does not store a selection and this harness never calls the switch
    // endpoint — so this clears what a person or an earlier branch left, not what the run made.
    $forgetStoredScope();

    $warm = $send($method, $url, $body);

    /*
     * A non-200 is a failure of the run, not a case that is merely empty. A 404 in particular
     * used to be reported in the same breath as "withheld" — and a benchmark that measures a
     * 404 in four milliseconds is measuring nothing while looking like a pass. The two profile
     * cases spent a cycle in that state because the harness was passing a local primary key
     * where the route takes an identity.
     */
    if (! in_array($warm['status'], [200, 201], true)) {
        printf("%-46s %s\n", $label, 'FAILED '.$warm['wrong'].' — '.mb_substr(preg_replace('/\s+/', ' ', $warm['body']) ?? '', 0, 48));
        $failed[$label] = $warm['wrong'];

        continue;
    }

    $payload = json_decode($warm['body'], true) ?: [];
    $figures = $availableFigures($payload);
    $rows = isset($expect['at']) ? $countAt($payload, $expect['at'][0]) : $rowCount($payload);
    $expect['rows'] = $expect['at'][1] ?? $expect['rows'] ?? null;
    $scope = $resolvedScope($payload);

    // The guard. A case that cannot show the product doing real work is not reported as a time.
    if (array_key_exists('ok', $expect) && $figures < $expect['ok']) {
        printf("%-46s %s\n", $label, "EMPTY — {$figures} figures available, expected at least {$expect['ok']}");
        $empty[$label] = "{$figures}/{$expect['ok']} figures";

        continue;
    }

    if ($expect['rows'] > 0 && $rows < $expect['rows']) {
        printf("%-46s %s\n", $label, "EMPTY — {$rows} rows, expected at least {$expect['rows']}");
        $empty[$label] = "{$rows}/{$expect['rows']} rows";

        continue;
    }

    $times = [];
    $work = [];
    $queries = [];

    if (getenv('BODIES')) { file_put_contents(getenv('BODIES').'/'.trim(preg_replace('/[^a-z0-9]+/i', '-', $label), '-').'.json', json_encode(json_decode($warm['body']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); }
    if (getenv('PROF')) { $GLOBALS['PFD']($label.' (first)', $warm['ms']); }
    for ($i = 0; $i < $runs; $i++) {
        if ($cold) {
            Cache::flush();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $send($method, $url, $body);
        DB::disableQueryLog();

        if ($result['status'] !== $warm['status']) {
            printf("%-46s %s\n", $label, 'FAILED '.$result['wrong'].', on run '.($i + 1));
            $failed[$label] = $result['wrong'].', on run '.($i + 1);

            continue 2;
        }

        $times[] = $result['ms']; if (getenv('PROF')) { $GLOBALS['PFD']($label, $result['ms']); }
        $work[] = $result['work'];
        $queries[] = count(DB::getQueryLog());
    }

    sort($times);
    $p = static fn (float $q): float => $times[max(0, (int) ceil($q * count($times)) - 1)];
    $p95 = $p(0.95);
    // The least, because what else runs on the machine makes a processor slower and never faster.
    $least = in_array(null, $work, true) ? null : round(min($work), 1);

    $results[$label] = [
        'p50' => round($p(0.5), 1),
        'p95' => round($p95, 1),
        'max' => round($times[count($times) - 1], 1),
        'work' => $least,
        'target' => $target,
        'queries' => (int) round(array_sum($queries) / count($queries)),
        'rows' => $rows,
        'figures' => $figures,
        'met' => $p95 <= $target,
        /*
         * What this figure was measured over. `scope_asked` is what the case's own URL named —
         * `all`, or the company ids — and `scope_resolved` is what the server said it answered
         * at, where the payload publishes `meta.company_scope`; null where it does not. Two
         * passes of the same case list in opposite orders must agree on both, and before this
         * was recorded there was no way to tell that they did not.
         */
        'scope_asked' => $scopeAsked[$label] ?? null,
        'scope_resolved' => $scope,
    ];

    if ($p95 > $target) {
        $over[] = $label;
    }

    printf(
        "%-46s %8.1f %8.1f %8.1f %8s %8d %7d %6d  %s\n",
        $label,
        $results[$label]['p50'],
        $p95,
        $results[$label]['max'],
        $least === null ? '-' : number_format($least, 1, '.', ''),
        $target,
        $results[$label]['queries'],
        $rows,
        $p95 > $target ? 'OVER' : '',
    );
}

foreach ($nothingThere as $label => $why) {
    printf("%-46s EMPTY — %s\n", $label, $why);
    $empty[$label] = $why;
}

echo str_repeat('─', 119), "\n";
printf(
    "%d measured, %d over target, %d withheld or empty, %d failed\n",
    count($results),
    count($over),
    count($empty),
    count($failed),
);

foreach ($over as $label) {
    printf("  OVER  %s — p95 %.1f ms against %d ms\n", $label, $results[$label]['p95'], $results[$label]['target']);
}

foreach ($empty as $label => $why) {
    printf("  EMPTY %s — %s\n", $label, $why);
}

foreach ($failed as $label => $why) {
    printf("  FAIL  %s — %s\n", $label, $why);
}

if ($options['json'] !== '') {
    // Which code gave these figures, and over how much. A figure without them can be compared with nothing.
    $root = dirname(__DIR__, 2);
    $git = static fn (string $what): string => trim((string) shell_exec('git -C '.escapeshellarg($root).' '.$what.' 2>/dev/null'));
    $held = static fn (string $table): int => (int) DB::table($table)->count();
    $memory = preg_match('/^MemTotal:\s+(\d+)/', (string) @file_get_contents('/proc/meminfo'), $said) === 1 ? intdiv((int) $said[1], 1024) : null;

    file_put_contents((string) $options['json'], json_encode([
        'commit' => $git('rev-parse HEAD'),
        'changed_since' => $git('status --porcelain -- backend tools') !== '',
        'measured_on' => date('Y-m-d'),
        'machine' => [
            'processors' => (int) trim((string) shell_exec('nproc 2>/dev/null')),
            'memory_mb' => $memory,
            'postgresql' => (string) DB::selectOne("select current_setting('server_version') as x")->x,
            'shared_buffers' => (string) DB::selectOne("select current_setting('shared_buffers') as x")->x,
            'cache_store' => (string) config('cache.default'),
        ],
        'holds' => [
            'odoo_accounts' => count($connectionIds), 'companies' => count($companyIds), ...array_combine(
                $tables = ['invoices', 'invoice_items', 'sales_orders', 'accounting_entry_lines', 'legal_entities', 'legal_obligations', 'legal_documents', 'compliance_records', 'compliance_evidence'],
                array_map($held, $tables),
            ),
        ],
        'database' => $options['database'],
        'runs' => $runs,
        'cache' => $cold ? 'cold' : 'warm',
        // How many processes wanted the processors in the minute before the first case and before the last.
        'load' => array_map(static fn (float $of): float => round($of, 1), array_filter([$busyAtFirst, sys_getloadavg()[0] ?? null], is_float(...))),
        'php' => PHP_VERSION,
        'bcmath' => extension_loaded('bcmath'),
        'opcache' => extension_loaded('Zend OPcache'),
        'period' => $period,
        'results' => $results,
        'empty' => $empty,
        'failed' => $failed,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

    printf("\nWritten to %s\n", $options['json']);
}

/*
 * 0 nothing to report · 2 a case was withheld as empty · 1 a case failed outright.
 *
 * A failure outranks an empty case: a 404 or a 500 means the harness measured nothing at all,
 * and §9's recipe should stop rather than publish a table with a hole in it.
 */
exit(match (true) {
    $failed !== [] => 1,
    $empty !== [] => 2,
    default => 0,
});
