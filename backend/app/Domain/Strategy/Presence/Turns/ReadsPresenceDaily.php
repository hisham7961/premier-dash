<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Turns;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use Carbon\CarbonImmutable;

/** Each night on the clock of the company: the sites whose week is over, every channel, and what follows from both. */
final readonly class ReadsPresenceDaily implements TakesATurn
{
    public function __construct(private PresenceAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.presence.read';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 3 && StrategyProfileVersion::query()->where('legal_entity_id', $company->id)->exists() ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);

        if (! $who->isReadyFor(Purpose::PRESENCE)->mayBegin()) {
            return new TurnTold(TurnTold::NOTHING, couldNot: [Said::of('strategy_presence.turn.no_address')]);
        }

        $told = $this->work->read($who, $turn);
        $advice = $turn->isStillWanted() ? $this->work->think($who) : 0;
        $counts = ['sites' => $told['sites'], 'pages' => $told['pages'], 'channels' => $told['channels'], 'posts' => $told['posts'], 'found' => $told['found'], 'advice' => $advice];

        return new TurnTold(match (true) {
            $told['is_over'] => TurnTold::PARTLY, $told['sites'] + $told['channels'] === 0 => TurnTold::NOTHING, default => TurnTold::DONE,
        }, [Said::of('strategy_presence.turn.read', $counts)], $told['is_over'] ? [Said::of('strategy_presence.turn.stopped')] : [], $counts);
    }
}
