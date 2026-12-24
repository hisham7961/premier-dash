<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;

/** Something a decision may rest on has changed. Whether it does is asked once, after the changes have settled. */
final readonly class BoardHears implements HearsOfAChange
{
    private const MATTERS = [Change::PROFILE, Change::SYNC, Change::LAW, Change::EVIDENCE, Change::PARTY];

    /** @param  \Closure(int): void  $lookAgain  puts the look at the decisions of one company into the queue */
    public function __construct(private \Closure $lookAgain) {}

    public function changed(LegalEntity $company, Change $change): void
    {
        if (in_array($change->kind, self::MATTERS, true) && StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $company->id)
            ->whereIn('state', [StrategyDecision::AWAITING_APPROVAL, StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS])->exists()) {
            ($this->lookAgain)((int) $company->id);
        }
    }
}
