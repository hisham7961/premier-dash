<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Obligations\EarlierPeriods;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Put on the list what earlier periods asked of one legal entity and nobody recorded.
 *
 * Beside the nightly evaluation and not within it. That one asks what the period of today asks and has to
 * be done within the night for every entity. This one asks each period of two years once, and again only
 * when the law or the records it was read from have changed.
 */
class LookBackAtDuties implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** A second attempt goes on where the first stopped: what was placed is found and not placed again. */
    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [600];

    public int $timeout = 900;

    public function __construct(public readonly int $legalEntityId)
    {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-look-back:'.$this->legalEntityId;
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(LegalEntityContext $context, EarlierPeriods $earlier): void
    {
        // The queue runs as nobody, so the job says whose records it may read.
        $context->runOnly($this->legalEntityId, function () use ($earlier): void {
            $entity = LegalEntity::query()->find($this->legalEntityId);

            // A planned entity is not yet a legal person and never owed anything.
            if ($entity instanceof LegalEntity && ! $entity->isPlanned()) {
                $earlier->look($entity);
            }
        });
    }

    /** One that was killed left its run open. It is closed here, so that the next night takes it up. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            $entity = LegalEntity::query()->find($this->legalEntityId);

            if ($entity instanceof LegalEntity) {
                app(MonitoringRuns::class)->wasCutOff(
                    $this->legalEntityId,
                    LegalMonitoringRun::LOOK_BACK,
                    app(EarlierPeriods::class)->slot($entity, app(EntityClock::class)->today($entity)),
                );
            }
        });
    }
}
