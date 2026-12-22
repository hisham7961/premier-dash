<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One turn of the legal officer for one legal entity, on the authority of whoever gave it leave.
 *
 * It carries the entity, the turn and nothing that was true when it was put in the queue. Handed out
 * twice it is one turn; cut off, it is taken up at the step that has no end.
 */
final class RunLegalOfficer implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public int $timeout = 900;

    public function __construct(
        public readonly int $legalEntityId,
        public readonly string $slot,
        public readonly string $cause = LegalOfficerRun::BY_SCHEDULE,
        public readonly ?int $askedBy = null,
    ) {
        $this->onQueue('legal');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return 'legal-officer:'.$this->legalEntityId;
    }

    /** A lock that nobody released is let go of after the longest three attempts can take. */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(LegalEntityContext $entities, OfficerCycle $cycle): void
    {
        $mandate = $entities->runOnly(
            $this->legalEntityId,
            fn (): ?LegalOfficerMandate => LegalOfficerMandate::query()->where('legal_entity_id', $this->legalEntityId)->first(),
        );

        if ($mandate instanceof LegalOfficerMandate) {
            $cycle->turn($mandate, $this->slot, $this->cause, $this->askedBy);
        }
    }

    /** What it had done stays done, and the run says it never got to the end. */
    public function failed(?Throwable $e): void
    {
        app(OfficerCycle::class)->wasCutOff($this->legalEntityId, $this->slot);
    }
}
