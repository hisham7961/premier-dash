<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Work\StandingTasks;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalStandingTask;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One turn of a piece of recurring legal work.
 *
 * It asks again who may, opens at most one task, and leaves a record whichever way it went. Nothing
 * is sent and nobody outside is told.
 */
class OpenStandingTask implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Its turn is taken before the work, so handing it out twice would do nothing the second time. */
    public array $backoff = [];

    public int $timeout = 60;

    /** @param  string  $dueAt  the moment that was due, so that a slow queue cannot take a later turn */
    public function __construct(
        public readonly int $standingTaskId,
        public readonly int $legalEntityId,
        public readonly string $dueAt,
    ) {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-standing-task:'.$this->standingTaskId;
    }

    public function uniqueFor(): int
    {
        return 60;
    }

    public function handle(LegalEntityContext $context, StandingTasks $standing, MonitoringRuns $runs): void
    {
        $context->runOnly($this->legalEntityId, function () use ($standing, $runs): void {
            $row = $this->instruction();
            $entity = LegalEntity::query()->find($this->legalEntityId);
            $now = CarbonImmutable::parse($this->dueAt);

            if ($row === null || $entity === null || ! $standing->isDue($row, $entity, $now)) {
                return;
            }

            $slot = $standing->claim($row, $entity, $now);

            if ($slot === null) {
                return;
            }

            $run = $runs->claim($entity, LegalMonitoringRun::STANDING_TASK, $row->id.':'.$slot, LegalMonitoringRun::BY_SCHEDULE, [
                'asked_by' => $row->owner_id,
            ]);

            $turn = $standing->carryOut($row, $entity, $now);

            if (! $run instanceof LegalMonitoringRun) {
                return;
            }

            if ($turn['outcome'] === LegalStandingTask::REFUSED) {
                $runs->refuse($run, (string) $turn['why']);

                return;
            }

            $runs->finish($run, $turn['outcome'] === LegalStandingTask::OPENED ? 1 : 0, [
                ['kind' => 'task', 'id' => (int) $turn['task']?->id],
            ]);
        });
    }

    /** The turn was taken and not finished. It is on record as that, on the instruction and on the run. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            $row = $this->instruction();

            if ($row === null || $row->last_slot === null || $row->last_outcome !== null) {
                return;
            }

            app(StandingTasks::class)->failed($row);

            $run = LegalMonitoringRun::query()
                ->where('legal_entity_id', $this->legalEntityId)
                ->where('subject', LegalMonitoringRun::STANDING_TASK)
                ->where('slot', $row->id.':'.$row->last_slot)
                ->where('state', LegalMonitoringRun::RUNNING)
                ->first();

            if ($run instanceof LegalMonitoringRun) {
                app(MonitoringRuns::class)->fail($run);
            }
        });
    }

    /** The instruction as it stands now, and only where it still belongs to the entity it was queued for. */
    private function instruction(): ?LegalStandingTask
    {
        return LegalStandingTask::query()->where('legal_entity_id', $this->legalEntityId)->find($this->standingTaskId);
    }
}
