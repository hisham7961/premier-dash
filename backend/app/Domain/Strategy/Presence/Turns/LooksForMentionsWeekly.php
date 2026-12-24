<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Turns;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use Carbon\CarbonImmutable;

/** Once a week, who else names us in public. Only words somebody marked as public are searched for. */
final readonly class LooksForMentionsWeekly implements TakesATurn
{
    public function __construct(private PresenceAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.presence.mentions';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 5 && StrategyProfileVersion::query()->where('legal_entity_id', $company->id)->exists() ? $now->format('o-\WW') : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);

        $told = $this->work->lookForMentions($who, $turn->slot, $turn);
        $told['new'] > 0 && $turn->isStillWanted() && $this->work->think($who);
        $counts = ['searches' => $told['searches'], 'pages' => $told['pages'], 'new' => $told['new']];

        return new TurnTold(match (true) {
            $told['is_over'] => TurnTold::PARTLY, $told['searches'] + $told['pages'] === 0 => TurnTold::NOTHING, default => TurnTold::DONE,
        }, [Said::of('strategy_presence.turn.looked', $counts)], $told['could_not'], $counts);
    }
}
