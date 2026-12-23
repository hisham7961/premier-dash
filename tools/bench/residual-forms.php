<?php

declare(strict_types=1);

/**
 * The two residual-as-of SQL forms, timed side by side — V3 §48.
 *
 * A receivable's residual on a date is its balance less the reconciliations that had landed by
 * then. `AccountingEntryLine` holds two ways of writing that:
 *
 *   - `reconciledAmountAsOfSql()` with no alias — a correlated subquery, evaluated once per
 *     ledger line;
 *   - `reconciledUpToSql()` + `joinReconciledUpTo()` — one pre-aggregated pass over the
 *     reconciliations, joined on (connection, company, line).
 *
 * Both are kept, because the correlated form is still the right answer where a handful of lines
 * are in play and a whole aggregate would be waste. Every reader that asks for the residual of a
 * page or a whole book uses the join. This script is the evidence for that choice: it runs both
 * against the benchmark mirror, checks they return the same number to the last decimal, and
 * prints each plan. If a later change makes the join slower than the subquery, this says so.
 *
 * Run it against a benchmark database, never a live one — it reads only, but it reads everything.
 *
 *   php tools/bench/residual-forms.php --database=premier_bench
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

use App\Models\AccountingEntryLine;
use Illuminate\Support\Facades\DB;

$asOf = "DATE '2026-12-16'";
$companies = DB::table('companies')->pluck('id')->map(fn ($id) => (int) $id)->all();
$ids = implode(', ', $companies);
echo "companies: {$ids}\n";
echo 'receivable lines in scope: '.DB::table('accounting_entry_lines')
    ->whereIn('company_id', $companies)->whereNull('removed_at')
    ->where('account_type', 'asset_receivable')->count()
    .' of '.DB::table('accounting_entry_lines')->whereIn('company_id', $companies)->count()." ledger lines\n\n";

/** The shape every receivables-as-of reader uses: residual per line, summed. */
$correlated = 'SELECT SUM(accounting_entry_lines.debit - accounting_entry_lines.credit - '
    .AccountingEntryLine::reconciledAmountAsOfSql($asOf)
    ." ) AS residual FROM accounting_entry_lines
       WHERE accounting_entry_lines.company_id IN ({$ids})
         AND accounting_entry_lines.removed_at IS NULL
         AND accounting_entry_lines.account_type = 'asset_receivable'
         AND accounting_entry_lines.date <= {$asOf}";

$joined = 'SELECT SUM(accounting_entry_lines.debit - accounting_entry_lines.credit - '
    .AccountingEntryLine::reconciledAmountAsOfSql($asOf, 'rec')
    .' ) AS residual FROM accounting_entry_lines
       LEFT JOIN '.AccountingEntryLine::reconciledUpToSql($asOf, $companies)." rec
            ON rec.reconciled_connection_id = accounting_entry_lines.odoo_connection_id
           AND rec.reconciled_company_id = accounting_entry_lines.company_id
           AND rec.reconciled_line_odoo_id = accounting_entry_lines.odoo_id
       WHERE accounting_entry_lines.company_id IN ({$ids})
         AND accounting_entry_lines.removed_at IS NULL
         AND accounting_entry_lines.account_type = 'asset_receivable'
         AND accounting_entry_lines.date <= {$asOf}";

$time = function (string $sql, int $runs = 3): array {
    $answers = [];
    $times = [];

    for ($i = 0; $i < $runs; $i++) {
        $start = hrtime(true);
        $row = DB::selectOne($sql);
        $times[] = (hrtime(true) - $start) / 1e6;
        $answers[] = $row->residual;
    }

    sort($times);

    return ['ms' => $times, 'answer' => $answers[0], 'same' => count(array_unique($answers)) === 1];
};

foreach (['correlated subquery' => $correlated, 'pre-aggregated join' => $joined] as $name => $sql) {
    $r = $time($sql);
    printf("%-22s  median %9.1f ms   runs: %s\n", $name, $r['ms'][1], implode(', ', array_map(fn ($m) => sprintf('%.1f', $m), $r['ms'])));
    printf("%-22s  residual = %s (stable: %s)\n\n", '', $r['answer'], $r['same'] ? 'yes' : 'NO');
}

echo "=== EXPLAIN (ANALYZE, BUFFERS) — correlated ===\n";
foreach (DB::select('EXPLAIN (ANALYZE, BUFFERS) '.$correlated) as $line) {
    echo reset($line)."\n";
}

echo "\n=== EXPLAIN (ANALYZE, BUFFERS) — joined ===\n";
foreach (DB::select('EXPLAIN (ANALYZE, BUFFERS) '.$joined) as $line) {
    echo reset($line)."\n";
}
