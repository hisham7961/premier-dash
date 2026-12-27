<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Continuity\Proposals;
use App\Domain\Enterprise\Procedures\Keeping;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Puts as questions what the center knows by now of what one company hangs on, and takes away the words of versions that were kept long enough. */
final class LookWhatWeHangOn implements ShouldBeUniqueUntilProcessing, ShouldQueue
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

    public function handle(LegalEntityContext $context, InsideOneCompany $inside, EnterpriseSwitch $center, Proposals $proposals, Keeping $keeping): void
    {
        $its = $context->runOnly($this->legalEntityId, fn (): LegalEntity => LegalEntity::query()->findOrFail($this->legalEntityId));
        $inside->run($its, static function () use ($its, $center, $proposals, $keeping): void {
            // How long words are kept was promised, whether the center is on or not.
            $keeping->work($its);
            $center->worksFor($its) && $proposals->look($its);
        });
    }

    public function failed(?Throwable $why): void
    {
        // What was found stands, and the next night looks at all of it again.
        Log::warning('Looking for what a company hangs on did not end.', ['legal_entity_id' => $this->legalEntityId, 'why' => $why === null ? null : $why::class]);
    }
}
