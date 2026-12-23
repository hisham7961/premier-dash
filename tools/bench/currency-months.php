<?php

declare(strict_types=1);

/**
 * What `MissingCurrencyRates` costs, and what the loop it replaced would cost — V3 §48.
 *
 * The check names the months in which documents were written in a currency no rate covers. It
 * used to answer that with one `exists()` per (company, base currency, document currency, month)
 * — so the cost of the old form is not a figure anyone has to remember: it is that grouping's row
 * count plus one for the grouping itself, and the grouping is still there to be counted. This
 * counts it, then runs the current check and reports the queries it actually issues.
 *
 * Run it against a benchmark database.
 *
 *   php tools/bench/currency-months.php --database=premier_bench
 */

$backend = dirname(__DIR__, 2).'/backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's own prints what broke and lets the script end with 0, as if nothing had.
restore_exception_handler();

$database = 'premier_bench';

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--database=')) {
        $database = substr($argument, 11);
    }
}

if (! str_contains($database, 'bench') && ! str_contains($database, 'perf')) {
    fwrite(STDERR, "Refusing to read {$database}: name a benchmark database.\n");
    exit(1);
}

config(['database.connections.pgsql.database' => $database]);
Illuminate\Support\Facades\DB::purge('pgsql');

echo "database: {$database}\n";

use App\Domain\Quality\Checks\MissingCurrencyRates;
use App\Domain\Quality\QualityScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$companies = DB::table('companies')->pluck('id')->map(fn ($id) => (int) $id)->all();
$user = User::query()->findOrFail(1);

$scope = QualityScope::of($user, $companies);

$months = DB::selectOne("
    select count(*) as n from (
        select o.company_id, c.currency_code as base, o.currency_code as code,
               date_trunc('month', o.date_order) as m
        from sales_orders o join companies c on c.id = o.company_id
        where o.company_id = any(?) and o.removed_at is null and o.currency_code <> c.currency_code
        group by 1,2,3,4
        union
        select i.company_id, c.currency_code, i.currency_code, date_trunc('month', i.invoice_date)
        from invoices i join companies c on c.id = i.company_id
        where i.company_id = any(?) and i.removed_at is null and i.invoice_date is not null
          and i.currency_code <> c.currency_code
        group by 1,2,3,4
    ) s", ['{'.implode(',', $companies).'}', '{'.implode(',', $companies).'}']);

$queries = 0;
$ms = 0.0;
DB::listen(function ($q) use (&$queries, &$ms): void {
    $queries++;
    $ms += $q->time;
});

$start = hrtime(true);
$findings = (new MissingCurrencyRates)->run($scope);
$wall = (hrtime(true) - $start) / 1e6;

printf("companies in scope      %s\n", implode(', ', $companies));
printf("currency-months found   %d  (the old form's `exists()` count, + 1 for its grouping)\n", (int) $months->n);
printf("queries now             %d\n", $queries);
printf("wall                    %.1f ms  (%.1f ms in the database)\n", $wall, $ms);
printf("findings                %d\n", count($findings));

printf("\nThe old form: one `exists()` per currency-month above, plus the grouping = %d queries.\n", (int) $months->n + 1);
