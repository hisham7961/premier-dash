<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\StrategyRivalChange;
use Carbon\CarbonImmutable;

/** Tells whoever may see the center of what weighs, once: one notice for a competitor and a look, however much was new. */
final readonly class RivalNews
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    /** @return int how many notices were handed on */
    public function tell(Knowledge $who): int
    {
        $new = StrategyRivalChange::query()->whateverItNeeds()->with(['party' => static fn ($party) => $party->whateverItNeeds()])
            ->where('weight', StrategyRivalChange::MATERIAL)->where('nature', StrategyRivalChange::OBSERVED)->whereNull('told_at')->where('is_news', true)
            ->whereHas('party', static fn ($party) => $party->whateverItNeeds()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]))->orderBy('id')->limit(500)->get();

        foreach ($new->groupBy('strategy_party_id') as $changes) {
            $party = $changes->first()->party;
            $said = Said::fromKept($changes->first()->said);
            $title = Said::of($changes->count() === 1 ? 'strategy_rivals.news.one' : 'strategy_rivals.news.several', ['who' => ['en' => $party->name, 'ar' => $party->name_ar ?? $party->name], 'count' => $changes->count()]);
            $this->dispatcher->dispatch(new Candidate(
                NotificationTypes::RIVAL_CHANGE, null, 'rival_change:'.$who->company->id.':'.$changes->first()->id, 'warning', $title->in('en'), $title->in('ar'), $said->in('en'), $said->in('ar'),
                data: ['party_id' => (int) $party->id, 'change_ids' => $changes->modelKeys()], deepLink: RivalLinks::party((int) $party->id),
                occurredAt: CarbonImmutable::instance($changes->first()->created_at), announceOnFirstRun: true, legalEntityId: (int) $who->company->id, alsoRequires: $party->needs,
            ), new DetectionWindow(null, CarbonImmutable::now()));
            StrategyRivalChange::query()->whateverItNeeds()->whereKey($changes->modelKeys())->update(['told_at' => now()]);
        }

        return $new->groupBy('strategy_party_id')->count();
    }
}
