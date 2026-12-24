<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Turns;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyPresencePlace;
use Carbon\CarbonImmutable;

/** Four times a day, whether each site of the company answers. One page of each, and nothing else. */
final readonly class KnocksAtOurSites implements TakesATurn
{
    public function __construct(private PresenceAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.presence.door';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return PresencePlaces::ours()->whateverItNeeds()->where('kind', StrategyPresencePlace::SITE)->exists() ? $now->setTime(intdiv($now->hour, 6) * 6, 0)->format('Y-m-d\TH') : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);

        $told = $this->work->knock($who, $turn->slot, $turn->until);

        return new TurnTold(match (true) {
            $told['is_over'] => TurnTold::PARTLY, $told['asked'] === 0 => TurnTold::NOTHING, default => TurnTold::DONE,
        }, [Said::of('strategy_presence.turn.asked', ['count' => $told['asked'], 'silent' => $told['silent']])], $told['is_over'] ? [Said::of('strategy_presence.turn.stopped')] : [], ['asked' => $told['asked'], 'silent' => $told['silent']]);
    }
}
