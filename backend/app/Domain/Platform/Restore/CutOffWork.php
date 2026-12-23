<?php

declare(strict_types=1);

namespace App\Domain\Platform\Restore;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Recovery\RecoveryDoor;
use App\Models\AccountRecovery;
use App\Models\AiAttachment;
use App\Models\AiBenchmarkRun;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\ReconciliationRun;
use App\Models\ReportExport;
use App\Models\SyncJob;
use App\Models\SyncRun;
use App\Models\User;
use Closure;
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

    public function __construct(private readonly LegalEntityContext $entities) {}

    /** @return array<string, int> */
    public function counts(): array
    {
        $count = static fn (array $one): int => $one[0]->count();

        return [...array_map($count, $this->ofThePlatform()), ...$this->ofEveryEntity($count)];
    }

    /** @return array<string, int> how many were closed */
    public function close(): array
    {
        $close = static fn (array $one): int => $one[0]->update($one[1]);

        return [...array_map($close, $this->ofThePlatform()), ...$this->ofEveryEntity($close)];
    }

    /** @return array<string, array{0: Builder<covariant \Illuminate\Database\Eloquent\Model>, 1: array<string, mixed>}> what is open, and what closes it */
    private function ofThePlatform(): array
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
            'files being read' => [
                AiAttachment::query()->where('state', AiAttachment::WAITING)->where('failure', AiAttachment::READING_QUEUED),
                ['state' => AiAttachment::FAILED, 'failure' => AiAttachment::READING_CUT_OFF],
            ],
            'benchmarks of a model' => [
                AiBenchmarkRun::query()->whereNotIn('state', AiBenchmarkRun::SETTLED),
                ['state' => AiBenchmarkRun::STOPPED, 'finished_at' => $now, 'detail' => self::WHY],
            ],
            // A link that was used or taken back after the backup was taken would work once more.
            'recoveries of an account' => [
                AccountRecovery::query()->open(),
                [...RecoveryDoor::nothingToUse(), 'state' => AccountRecovery::EXPIRED, 'ended_at' => $now],
            ],
            'accounts such a recovery kept shut' => [
                User::query()->withTrashed()->whereNotNull('recovering_since'),
                ['recovering_since' => null],
            ],
        ];
    }

    /** @return array<string, array{0: Builder<covariant \Illuminate\Database\Eloquent\Model>, 1: array<string, mixed>}> the same, of the one entity in view */
    private function ofOneEntity(): array
    {
        $now = now();

        return [
            'turns of the legal officer' => [
                LegalOfficerRun::query()->where('state', LegalOfficerRun::RUNNING),
                ['state' => LegalOfficerRun::FAILED, 'why' => 'it_was_cut_off', 'finished_at' => $now],
            ],
            'steps of a turn' => [
                LegalOfficerStep::query()->where('state', LegalOfficerStep::RUNNING),
                ['state' => LegalOfficerStep::FAILED, 'why' => 'it_was_cut_off', 'finished_at' => $now],
            ],
            'reviews by the executives' => [
                LegalExecutiveRun::query()->whereNotIn('state', LegalExecutiveRun::OVER),
                ['state' => LegalExecutiveRun::FAILED, 'why' => 'was_cut_off', 'finished_at' => $now],
            ],
        ];
    }

    /**
     * @param  Closure(array{0: Builder<covariant \Illuminate\Database\Eloquent\Model>, 1: array<string, mixed>}): int  $each
     * @return array<string, int>
     */
    private function ofEveryEntity(Closure $each): array
    {
        $sums = array_map(static fn (): int => 0, $this->ofOneEntity());

        foreach ($this->everyEntity() as $id) {
            foreach ($this->entities->runOnly($id, fn (): array => array_map($each, $this->ofOneEntity())) as $what => $count) {
                $sums[$what] += $count;
            }
        }

        return $sums;
    }

    /** @return list<int> */
    private function everyEntity(): array
    {
        return $this->entities->runUnscoped(static fn (): array => LegalEntity::query()->orderBy('id')->pluck('id')->map(intval(...))->all());
    }
}
