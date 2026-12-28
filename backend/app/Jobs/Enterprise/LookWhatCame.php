<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\WhatIf\Coming\WhatCame;
use App\Models\LegalEntity;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Says of one company what may come in the week or month that begins today, and puts beside older words what came. */
final class LookWhatCame implements ShouldBeUniqueUntilProcessing, ShouldQueue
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

    public function handle(LegalEntityContext $context, EnterpriseSwitch $center, WhatCame $came): void
    {
        $its = $context->runOnly($this->legalEntityId, fn (): LegalEntity => LegalEntity::query()->findOrFail($this->legalEntityId));
        $center->worksFor($its) && $came->look($its);
    }

    public function failed(?Throwable $why): void
    {
        // What was not said today is not said afterwards: a word that comes later is no forecast.
        Log::warning('Looking what came of a company did not end.', ['legal_entity_id' => $this->legalEntityId, 'why' => $why === null ? null : $why::class]);
    }
}
