<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use Illuminate\Console\Command;

/**
 * The operator's view of synchronisation: what is fresh, what is stale, what is failing.
 *
 * Freshness is reported, never assumed. Everything the dashboard shows carries the same
 * state this command prints.
 */
class OdooSyncStatus extends Command
{
    protected $signature = 'odoo:status {--errors : Also list unresolved sync errors}';

    protected $description = 'Show synchronisation freshness and health';

    public function handle(OdooConnection $connection): int
    {
        $this->line("Connection: {$connection->name} ({$connection->provider})");
        $this->line("Endpoint:   {$connection->base_url}");
        $this->line('Health:     '.$connection->health_state
            .($connection->last_health_check_at ? ' as of '.$connection->last_health_check_at->diffForHumans() : ' (never checked)'));
        $this->line('Circuit:    '.$connection->circuit_state);
        $this->line('Verified read-only: '.($connection->verified_at?->toDateTimeString() ?? 'NO'));
        $this->line('API key:    '.($connection->api_key_last_four
            ? "…{$connection->api_key_last_four}".($connection->api_key_expires_at ? ', expires '.$connection->api_key_expires_at->toDateString() : '')
            : 'none installed'));
        $this->newLine();

        $rows = [];
        $stale = 0;

        $checkpoints = SyncCheckpoint::query()
            ->where('odoo_connection_id', $connection->id)
            ->orderBy('id')
            ->get()
            ->each(fn (SyncCheckpoint $checkpoint) => $checkpoint->setRelation('connection', $connection));

        foreach ($checkpoints as $cp) {
            $isStale = $cp->isStale();
            $stale += $isStale ? 1 : 0;

            $rows[] = [
                $cp->step_key,
                $cp->model,
                $cp->last_success_at?->diffForHumans() ?? 'never',
                $cp->intervalSeconds().'s',
                $isStale ? 'STALE' : 'fresh',
                number_format($cp->total_records),
                $cp->consecutive_failures ?: '',
            ];
        }

        $this->table(['Step', 'Model', 'Last success', 'Interval', 'State', 'Records', 'Fails'], $rows);

        $recent = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('status', ['failed', 'partial'])
            ->latest('id')
            ->limit(5)
            ->get();

        if ($recent->isNotEmpty()) {
            $this->newLine();
            $this->warn('Recent failed or partial runs:');

            foreach ($recent as $job) {
                $this->line("  {$job->created_at?->toDateTimeString()}  {$job->step_key} [{$job->status}] {$job->error_summary}");
            }
        }

        $unresolved = SyncError::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereNull('resolved_at')
            ->count();

        $this->newLine();
        $this->line("Stale steps: {$stale} of ".count($rows).'   Unresolved errors: '.$unresolved);

        if ($this->option('errors') && $unresolved > 0) {
            $this->newLine();

            foreach (SyncError::query()->where('odoo_connection_id', $connection->id)->whereNull('resolved_at')->latest('id')->limit(20)->get() as $err) {
                $this->line("  [{$err->severity}/{$err->error_code}] {$err->model} — {$err->message}");
            }
        }

        return $stale > 0 ? self::FAILURE : self::SUCCESS;
    }
}
