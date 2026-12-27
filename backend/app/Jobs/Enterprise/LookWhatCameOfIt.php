<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Assurance\Leaks;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Value\AfterTheirDays;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Looks for money that seems to be missing at one company, and at what came of its improvements. */
final class LookWhatCameOfIt implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 120;

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $legalEntityId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->legalEntityId;
    }

    public function handle(LegalEntityContext $context, InsideOneCompany $inside, EnterpriseSwitch $center, Leaks $leaks, AfterTheirDays $after): void
    {
        $its = $context->runOnly($this->legalEntityId, fn (): LegalEntity => LegalEntity::query()->findOrFail($this->legalEntityId));
        $inside->run($its, static function () use ($its, $center, $leaks, $after): void {
            if ($center->worksFor($its)) {
                // What came in is known before anybody asks what an improvement brought back.
                $leaks->look($its);
                $after->look($its);
            }
        });
    }

    public function failed(?Throwable $why): void
    {
        // What was found stands, and the next night looks at all of it again.
        Log::warning('Looking for missing money and for what improvements brought did not end.', ['legal_entity_id' => $this->legalEntityId, 'why' => $why === null ? null : $why::class]);
    }
}
