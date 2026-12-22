<?php

declare(strict_types=1);

namespace App\Domain\Platform\Restore;

use App\Models\AiBenchmarkRun;
use App\Models\ReconciliationRun;
use App\Models\ReportExport;
use App\Models\SyncJob;
use App\Models\SyncRun;
use Illuminate\Database\Eloquent\Builder;

/**
 * Records that say something is under way, in a database that was copied while it was.
 *
 * The work they describe stopped with the database they were copied from, so each would read as
 * running for good, or hold its account until it is noticed. A pass over a company is not among
 * them: one that did not finish is taken up again by itself after half an hour.
 */
final class CutOffWork
{
    public const WHY = 'It was under way when the backup that has been restored was taken.';

    /** @return array<string, int> */
    public function counts(): array
    {
        return array_map(static fn (array $one): int => $one[0]->count(), $this->under());
    }

    /** @return array<string, int> how many were closed */
    public function close(): array
    {
        return array_map(static fn (array $one): int => $one[0]->update($one[1]), $this->under());
    }

    /** @return array<string, array{0: Builder<covariant \Illuminate\Database\Eloquent\Model>, 1: array<string, mixed>}> what is open, and what closes it */
    private function under(): array
    {
        $now = now();

        return [
            'readings of an Odoo account' => [
                SyncRun::query()->whereIn('status', SyncRun::ACTIVE),
                ['status' => 'abandoned', 'finished_at' => $now],
            ],
            'steps of a reading' => [
                SyncJob::query()->whereIn('status', ['queued', 'running']),
                ['status' => 'failed', 'finished_at' => $now, 'error_summary' => self::WHY],
            ],
            'comparisons with Odoo' => [
                ReconciliationRun::query()->where('state', ReconciliationRun::RUNNING),
                ['state' => ReconciliationRun::STOPPED, 'finished_at' => $now, 'note' => self::WHY],
            ],
            'reports being made' => [
                ReportExport::query()->whereIn('status', ReportExport::IN_FLIGHT),
                ['status' => ReportExport::FAILED, 'completed_at' => $now, 'error' => 'The report stopped before it finished. Run it again.'],
            ],
            'benchmarks of a model' => [
                AiBenchmarkRun::query()->whereNotIn('state', AiBenchmarkRun::SETTLED),
                ['state' => AiBenchmarkRun::STOPPED, 'finished_at' => $now, 'detail' => self::WHY],
            ],
        ];
    }
}
