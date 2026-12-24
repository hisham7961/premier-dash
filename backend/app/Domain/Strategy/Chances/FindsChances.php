<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunityLook;
use Carbon\CarbonImmutable;

/** Looks for opportunities each day without being asked, once the night's books are in. */
final readonly class FindsChances implements TakesATurn
{
    public const NAME = 'strategy.chances.look';

    private const FROM_HOUR = 6;

    public function __construct(private LookForChances $looks, private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    /** A look that ran out of time names itself anew, so it is taken up again; one whose worker died keeps its name. */
    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        $asked = StrategyOpportunityLook::query()->where('legal_entity_id', $company->id)->where('slot', 'like', 'asked.%')->where('state', '!=', StrategyOpportunityLook::DONE)->orderBy('id')->first();

        if ($asked !== null) {
            return $asked->slot.'.'.$asked->parts;
        }

        $look = StrategyOpportunityLook::query()->where('legal_entity_id', $company->id)->where('slot', $now->toDateString())->first();

        return $now->hour < self::FROM_HOUR || $look?->state === StrategyOpportunityLook::DONE ? null : $now->toDateString().'.'.($look->parts ?? 0);
    }

    public function take(Turn $turn): TurnTold
    {
        $today = $this->clock->today($turn->company);
        $of = ['legal_entity_id' => $turn->company->id];
        $who = $this->knowledge->of($turn->company);
        $look = StrategyOpportunityLook::query()->where($of)->where('slot', 'like', 'asked.%')->where('state', '!=', StrategyOpportunityLook::DONE)->orderBy('id')->first()
            ?? StrategyOpportunityLook::query()->createOrFirst([...$of, 'slot' => $today->toDateString()], ['state' => StrategyOpportunityLook::RUNNING, 'profile_version_id' => $who->versionId, 'started_at' => now()]);

        if ($look->state === StrategyOpportunityLook::DONE) {
            return new TurnTold(TurnTold::NOTHING);
        }

        $isWhole = $this->looks->look($who, $look, $today, $turn->hasTimeLeft(...));

        // What came of it is for those who may see it; that somebody looked is for everybody.
        return new TurnTold($isWhole ? TurnTold::DONE : TurnTold::PARTLY, [Said::of('strategy_chances.turn.looked')], $isWhole ? [] : [Said::of('strategy_chances.turn.no_time')]);
    }
}
