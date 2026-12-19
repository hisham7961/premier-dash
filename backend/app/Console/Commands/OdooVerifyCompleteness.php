<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\CompletenessVerifier;
use App\Domain\Sync\MapperRegistry;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Console\Command;

/**
 * Compare what Odoo holds with what the mirror holds, step by step and company by company.
 *
 * READ-ONLY on both sides: it issues search_count and search_read (ids only) to Odoo and
 * reads the mirror. It changes nothing, and it never treats a count it could not obtain as
 * zero.
 */
class OdooVerifyCompleteness extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:verify-completeness
                            {--connection= : The Odoo account this is about (id or name)}
                            {--all : Every active Odoo account}
                            {--step=* : Only these step keys}
                            {--no-ids : Compare counts only; do not read ids}
                            {--no-companies : Skip the per-company breakdown}
                            {--json : Machine-readable output}';

    protected $description = 'Read-only: compare Odoo record counts (and ids) with the local mirror';

    public function handle(ProviderFactory $providers): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->runFor($providers->for($connection), $connection));
        }

        return $worst;
    }

    /**
     * The command's work, for ONE named account.
     */
    private function runFor(OdooProvider $provider, OdooConnection $connection): int
    {
        $steps = $this->option('step') ?: null;

        foreach ($steps ?? [] as $key) {
            if (MapperRegistry::step($key) === null) {
                $this->error("Unknown step '{$key}'.");

                return self::FAILURE;
            }
        }

        if ($provider->isDemo()) {
            $this->comment('This connection serves DEMO data: the comparison is against the demo dataset, not a real Odoo.');
        }

        $result = (new CompletenessVerifier($provider, $connection))
            ->verify($steps, ! $this->option('no-ids'), ! $this->option('no-companies'));

        $names = Company::query()->pluck('name', 'id');

        $rows = array_map(static fn ($r): array => [
            'step' => $r->step_key,
            'company' => $r->company_id === null ? 'all' : (string) ($names[$r->company_id] ?? $r->company_id),
            'status' => $r->status,
            'odoo' => $r->source_count,
            'mirror' => $r->local_count,
            'missing' => $r->missing_count,
            'unexpected' => $r->unexpected_count,
            'demo' => $r->demo_count,
            'ids' => $r->ids_compared ? 'yes' : 'no',
            'missing_sample' => $r->missing_sample,
            'note' => $r->note,
        ], $result['rows']);

        if ($this->option('json')) {
            $this->line(json_encode(['batch_id' => $result['batch_id'], 'rows' => $rows], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(
            ['Step', 'Company', 'Status', 'Odoo', 'Mirror', 'Missing', 'Unexpected', 'Demo', 'Ids'],
            array_map(static fn (array $r): array => [
                $r['step'], $r['company'], $r['status'],
                $r['odoo'] === null ? '—' : number_format($r['odoo']),
                number_format($r['mirror']),
                $r['missing'] === null ? '—' : number_format($r['missing']),
                $r['unexpected'] === null ? '—' : number_format($r['unexpected']),
                number_format($r['demo']),
                $r['ids'],
            ], $rows),
        );

        $incomplete = array_filter($rows, static fn (array $r): bool => $r['company'] === 'all' && $r['status'] !== 'complete' && $r['status'] !== 'unavailable');

        $this->newLine();

        if ($incomplete === []) {
            $this->info('Every installed model matches Odoo.');
        } else {
            $this->warn(count($incomplete).' step(s) do not match Odoo. Run a full historical import, then verify again.');

            foreach ($rows as $r) {
                if ($r['company'] === 'all' && ! empty($r['missing_sample'])) {
                    $this->line("  {$r['step']}: missing Odoo ids e.g. ".implode(', ', $r['missing_sample']));
                }
            }
        }

        return self::SUCCESS;
    }
}
