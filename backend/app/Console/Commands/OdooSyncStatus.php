<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Odoo\KeyLife;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Sync\AccountCheck;
use App\Domain\Sync\AccountHealth;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\SyncError;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * The operator's view of synchronisation: what is fresh, what is stale, what is failing.
 *
 * Freshness is reported, never assumed. Everything the dashboard shows carries the same
 * state this command prints.
 */
class OdooSyncStatus extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:status
                            {--connection= : The Odoo account to report on (id or name)}
                            {--all : Report on every active Odoo account}
                            {--errors : Also list unresolved sync errors}';

    protected $description = 'Show synchronisation freshness and health';

    public function handle(): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->reportOn($connection));
        }

        return $worst;
    }

    private function reportOn(OdooConnection $connection): int
    {
        $this->line("Connection: {$connection->name} ({$connection->provider})");
        $this->line("Endpoint:   {$connection->base_url}");
        $health = AccountHealth::of($connection);
        $this->line('Health:     '.$health['state']
            .($connection->last_health_check_at ? ' as of '.$connection->last_health_check_at->diffForHumans() : ' (never checked)'));

        if ($health['reason'] !== null) {
            $this->line('Because:    '.$health['reason']['title']['en'].'. '.$health['reason']['fix']['en']);
        }

        $this->line('Circuit:    '.$health['circuit_state'].($health['retry_at'] === null ? '' : ', asked again at '.CarbonImmutable::parse($health['retry_at'])->toDateTimeString()));
        $this->line('Verified read-only: '.($connection->verified_at?->toDateTimeString() ?? 'NO'));
        $this->line('API key:    '.($connection->api_key_last_four
            ? "…{$connection->api_key_last_four}".match (KeyLife::state($connection)) {
                KeyLife::ON_A_DAY => ', expires '.KeyLife::endsAt($connection)?->toDateString(),
                KeyLife::NEVER => ', without an end date',
                default => ', no end date recorded',
            }
            : 'none installed'));

        $left = OdooSetupGuide::blockingSynchronisation($connection);
        $this->line('Synchronises: '.($left === null
            ? 'yes'
            : 'NO, '.__('odoo.setup.step.'.$left['key'], [], 'en').'. '.__('odoo.setup.reason.'.$left['reason'], [], 'en')));

        if ($connection->carried_over_at !== null) {
            $this->line('Note:       '.__('odoo.setup.carried_over', [], 'en'));
        }

        $first = FirstReading::of($connection);
        $this->line('First reading: '.match ($first['state']) {
            FirstReading::ENDED => 'ended '.$connection->initial_sync_completed_at?->toDateTimeString(),
            FirstReading::UNDER_WAY => "under way, {$first['arrived']} of {$first['datasets']} datasets have arrived",
            default => 'not begun',
        });

        foreach ($first['missing'] as $one) {
            // While it is under way most of them are simply still to come.
            if ($one['state'] !== FirstReading::ON_ITS_WAY) {
                $this->line("  Not read: {$one['dataset']}. {$one['reason']['title']['en']}. {$one['reason']['fix']['en']}");
            }
        }

        if (($state = AccountCheck::progress($connection)) === AccountCheck::READING || $state === AccountCheck::UNFINISHED) {
            $this->line('Last test:  '.__('odoo.test.'.$state, [], 'en'));
        }

        foreach (['may_change' => 'May change', 'may_not_read' => 'May not read', 'unanswered' => 'No answer about'] as $key => $words) {
            if (($models = $connection->server_capabilities[$key] ?? []) !== []) {
                $this->line($words.': '.implode('; ', $models));
            }
        }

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
