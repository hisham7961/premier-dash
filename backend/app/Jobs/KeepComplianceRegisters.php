<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Modules\ComplianceUpkeep;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The daily upkeep of one entity's compliance registers.
 *
 * One entity a job, so a failure is one entity's and the next night picks it up. Running it twice
 * changes nothing the second time, so it is tried once more a little later.
 */
class KeepComplianceRegisters implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [300];

    public int $timeout = 300;

    public function __construct(public readonly int $legalEntityId)
    {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'compliance-registers:'.$this->legalEntityId;
    }

    /** No longer than the job itself, or a dropped lock would silently cost this entity a night. */
    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(LegalEntityContext $context, ComplianceUpkeep $upkeep): void
    {
        // The queue runs as nobody. All of this is about the one entity it was queued for.
        $context->runOnly($this->legalEntityId, function () use ($upkeep): void {
            $entity = LegalEntity::query()->find($this->legalEntityId);

            if ($entity instanceof LegalEntity) {
                // Counts and ids. What was erased is not named in a log that outlives it.
                Log::info('legal.compliance_registers_kept', ['legal_entity_id' => (int) $entity->id, ...$upkeep->of($entity)]);
            }
        });
    }

    /** The registers keep what they had, and the next night takes this up again. */
    public function failed(?Throwable $e): void
    {
        Log::warning('legal.compliance_registers_not_kept', [
            'legal_entity_id' => $this->legalEntityId, 'because' => $e === null ? null : $e::class,
        ]);
    }
}
