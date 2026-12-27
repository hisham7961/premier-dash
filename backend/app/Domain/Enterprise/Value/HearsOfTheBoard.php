<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Enterprise\LookWhatCameOfIt;
use App\Models\EnterpriseImprovementLink;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;

/** An improvement that was brought to the board moves on once the board said something about it. */
final readonly class HearsOfTheBoard implements HearsOfAChange
{
    public function changed(LegalEntity $company, Change $change): void
    {
        $change->kind === Change::PLAN && $change->recordType === (new StrategyDecision)->getTable() && $change->recordId !== null
            && EnterpriseImprovementLink::query()->where(['legal_entity_id' => $company->id, 'kind' => EnterpriseImprovementLink::DECISION, 'record_id' => $change->recordId])->exists() && LookWhatCameOfIt::dispatch((int) $company->id);
    }
}
