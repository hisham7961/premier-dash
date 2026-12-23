<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Reconciliation\InvoiceLineRefresh;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Console\Command;

/**
 * Where the invoice lines of an account stand, and the next command to type.
 *
 * It changes nothing and asks Odoo nothing. `docs/v4/DEPLOYMENT_AND_ROLLBACK.md` has the whole order.
 */
final class OdooInvoiceLines extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:invoice-lines
                            {--connection= : The Odoo account to report on (id or name)}
                            {--all : Report on every active Odoo account}';

    protected $description = 'Say whether the invoice lines of an account are known well enough to count units, and what to do next';

    public function handle(): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $settled = true;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $settled = $this->reportOn($connection) && $settled;
        }

        return $settled ? self::SUCCESS : self::FAILURE;
    }

    private function reportOn(OdooConnection $connection): bool
    {
        $now = InvoiceLineRefresh::of($connection);
        $n = static fn (int $number): string => number_format($number);
        $names = Company::withoutGlobalScopes()->whereIn('id', array_column($now['companies'], 'company_id'))->pluck('name', 'id');

        $this->table(['Company', 'Lines held', 'Kind known', 'Kind not known', 'Not of the document', 'Down payment or not: no answer', 'Marked as gone'], array_map(static fn (array $row): array => [
            $names[$row['company_id']] ?? '#'.$row['company_id'],
            $n($row['held']), $n($row['of_a_known_kind']), $n($row['of_no_known_kind']), $n($row['not_of_the_document']), $n($row['no_down_payment_answer']), $n($row['marked_gone']),
        ], $now['companies']));

        if (($last = $now['last_pass']) !== null) {
            $this->line("Last reconciliation: {$last['status']}, ".($last['finished_at'] ?? $last['started_at'] ?? 'not started')
                .". Read {$n($last['read'])}, marked as gone {$n($last['marked_gone'])}, refused {$n($last['refused'])}.");
        }

        foreach ($now['companies'] as $row) {
            if (! $row['is_read'] && $row['held'] > 0) {
                $this->warn("{$names[$row['company_id']]} is archived, so Odoo is not asked for its {$n($row['held'])} lines and a reconciliation takes them for gone.");
            }
        }

        $command = "php artisan odoo:sync --connection={$connection->id} --step=".InvoiceLineRefresh::STEP.' --mode=reconcile';
        $seconds = $now['expected']['seconds'];
        $unanswered = $n($now['no_down_payment_answer']).' of '.$n($now['held']);
        $this->newLine();

        match ($now['state']) {
            InvoiceLineRefresh::NOTHING_HELD => $this->info('No invoice line of this account is held here.'),
            InvoiceLineRefresh::DONE => $this->info('Every line held is known to be a line of its document, and Odoo has said of each whether it is a down payment. Quantities can be counted.'),
            InvoiceLineRefresh::UNDER_WAY => $this->line('A reconciliation of these lines is running.'),
            InvoiceLineRefresh::NOT_SAID => $this->warn('This Odoo does not say what kind of line each one is; Odoo 16 is the first that does. Quantities taken from invoices stay unavailable. Amounts are not touched by it.'),
            InvoiceLineRefresh::READ_AGAIN => $this->warn('Quantities taken from these lines are not to be trusted yet. Read them again from Odoo:'."\n  ".$command),
            InvoiceLineRefresh::ALLOW => $this->allow($now, $command),
            InvoiceLineRefresh::DOWN_PAYMENTS_NOT_READ => $this->warn("Every line held is known to be a line of its document. For {$unanswered} lines Odoo has not been asked whether they are a down payment, so quantities count them and are shown as estimates. Read them again from Odoo:\n  ".$command),
            InvoiceLineRefresh::DOWN_PAYMENTS_NOT_SAID => $this->warn("Every line held is known to be a line of its document. This Odoo has no field that says whether a line is a down payment, so quantities count {$unanswered} lines without knowing it and stay estimates. There is nothing more to do here, and amounts are not affected."),
        };

        if (in_array($now['state'], InvoiceLineRefresh::READING_HELPS, true)) {
            $this->line('At most '.$n($now['expected']['requests']).' requests to Odoo, all of them reads. '.($seconds === null
                ? 'No earlier pass says how long that takes here.'
                : 'At the speed of earlier passes: '.($seconds < 60 ? 'under a minute.' : 'about '.(int) ceil($seconds / 60).' minutes.')));
        }

        return in_array($now['state'], [InvoiceLineRefresh::NOTHING_HELD, InvoiceLineRefresh::DONE], true);
    }

    /** @param  array<string, mixed>  $now */
    private function allow(array $now, string $command): void
    {
        $go = $now['would_go'];

        $this->warn('Odoo was asked for every line and did not return '.number_format($now['last_pass']['refused']).'. That is more than '
            .$now['percent_allowed_unasked'].' percent of what is held, so nothing was marked as gone.');
        $this->line('They are '.number_format($go['lines']).' lines on '.number_format($go['documents']).' documents, with a quantity of '.$go['quantity'].'.');

        $go['documents_whose_money_would_change'] === 0
            ? $this->line('On every one of these documents their amounts cancel out, as the two halves of a cost posting do. Marking them as gone changes no amount.')
            : $this->error(number_format($go['documents_whose_money_would_change']).' of these documents would also lose money by it. Look at some of them in Odoo first: a line that was deleted there, or a right to read that was taken away.');

        $this->line('To mark them as gone:'."\n  ".$command.' --allow-large-removal --at-most='.$now['last_pass']['refused']);
        $this->line('Nothing is deleted and nothing is written to Odoo. odoo:mirror-repair puts a pass back.');
    }
}
