<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Reconciliation\ComparisonNote;
use App\Domain\Reconciliation\FinancialReconciler;
use App\Jobs\ReconcileOdooFinancials;
use App\Models\OdooConnection;
use App\Models\ReconciliationCheck;
use App\Models\ReconciliationRun;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Ask Odoo for the sums this platform shows, and put them beside the ones worked out here.
 *
 * Read-only on both sides. The comparison is the one the page starts, in passes on the account's own
 * queue, and each account is compared with its own Odoo: nothing is added up across two of them.
 */
class OdooCompareFigures extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:compare-figures
                            {--connection= : The Odoo account this is about (id or name)}
                            {--all : Every active Odoo account, each on its own}
                            {--from= : The first day (YYYY-MM-DD), twelve months back where none is given}
                            {--to= : The last day (YYYY-MM-DD), today where none is given}
                            {--status : Say how the last comparison stands and start none}';

    protected $description = 'Read-only: compare sums of sales, invoices, payments, tax and stock with Odoo, one account at a time';

    public function handle(): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        [$from, $to] = [$this->day('from'), $this->day('to')];

        if ($from === false || $to === false) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->option('status') ? $this->tell($connection) : $this->start($connection, $from, $to));
        }

        return $worst;
    }

    private function start(OdooConnection $connection, ?string $from, ?string $to): int
    {
        $refusal = FinancialReconciler::refusal($connection);

        if ($refusal !== null) {
            $this->error(self::plain($refusal['message']));

            return self::FAILURE;
        }

        $run = FinancialReconciler::plan($connection, null, $from, $to);
        ReconcileOdooFinancials::dispatch($connection->id, $run->id);

        $this->info("Queued a comparison of {$connection->name} from {$run->from_date} to {$run->to_date}, in {$run->units_total} parts.");
        $this->line('Look at it with --status, or on the page for source reconciliation.');

        return self::SUCCESS;
    }

    private function tell(OdooConnection $connection): int
    {
        $run = ReconciliationRun::query()->where('odoo_connection_id', $connection->id)->latest('id')->first();

        if ($run === null) {
            $this->line("Nothing of {$connection->name} has been compared yet. That is not the same as agreement.");

            return self::SUCCESS;
        }

        $counted = ReconciliationCheck::query()->where('batch_id', $run->batch_id)->pluck('status')->countBy();

        $this->line("{$connection->name}, from {$run->from_date} to {$run->to_date}: {$run->state}, {$run->units_done} of {$run->units_total} parts done.");

        foreach (FinancialReconciler::STATUSES as $status) {
            if (($counted[$status] ?? 0) > 0) {
                $this->line('  '.str_replace('_', ' ', $status).': '.$counted[$status]);
            }
        }

        $why = ComparisonNote::endedBecause($run->note);

        if ($why !== null) {
            $this->warn($why['en']);
        }

        return self::SUCCESS;
    }

    /** @return string|false|null false where something else than a day was given */
    private function day(string $option): string|false|null
    {
        $given = $this->option($option);

        if ($given === null || $given === '') {
            return null;
        }

        if (CarbonImmutable::hasFormat((string) $given, 'Y-m-d')) {
            return (string) $given;
        }

        $this->error("--{$option} takes a day, written YYYY-MM-DD.");

        return false;
    }

    /** Without the marks that keep a name in its place inside Arabic, which a terminal shows as boxes. */
    private static function plain(string $said): string
    {
        return str_replace(["\u{2068}", "\u{2069}"], '', $said);
    }
}
