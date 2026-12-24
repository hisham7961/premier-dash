<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyResearchRun;
use Carbon\CarbonImmutable;

/**
 * Looks for what nobody has asked for: every three days one kind of thing, in turn, so that each comes round in about
 * five weeks. It takes little, and what it finds is a suggestion like any other.
 */
final readonly class LooksByItself implements TakesATurn
{
    private const EVERY_DAYS = 3;

    /** Nobody is waiting for it, and sites are quieter. */
    private const FROM_HOUR = 3;

    private const TAKES = ['searches' => 6, 'pages' => 25, 'sites' => 8, 'renders' => 1];

    private const IN_TURN = [
        PartyRole::COMPETITOR, AimKind::PRODUCT, PartyRole::SUPPLIER, AimKind::TREND, PartyRole::MARKETPLACE, PartyRole::DISTRIBUTOR,
        PartyRole::COMPETITOR, AimKind::MARKET, PartyRole::PARTNER, AimKind::APP, PartyRole::MANUFACTURER, AimKind::REPORT, AimKind::SOURCE,
    ];

    public function __construct(private ResearchRuns $runs, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.look.discovery';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        $isTheDay = self::dayNumber($now) % self::EVERY_DAYS === (int) $company->id % self::EVERY_DAYS;

        return $isTheDay && $now->hour >= self::FROM_HOUR && $this->knowledge->of($company)->isReadyFor(Purpose::RESEARCH)->mayBegin() ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $kind = self::IN_TURN[intdiv(self::dayNumber(CarbonImmutable::parse($turn->slot)), self::EVERY_DAYS) % count(self::IN_TURN)];
        [$run, $problems] = $this->runs->start($who, new Aim($kind, limits: self::TAKES), null);

        if ($run === null) {
            return new TurnTold(TurnTold::NOTHING, couldNot: array_map(static fn (string $one): Said => Said::of('strategy_look.problems.'.$one), $problems));
        }

        $run = $this->runs->carryOn($run, $who, $turn->until);
        $found = $run->finds()->where('strength', '!=', 'set_aside')->count();

        return in_array($run->state, StrategyResearchRun::OPEN, true)
            ? new TurnTold(TurnTold::PARTLY, couldNot: [Said::of('strategy_look.turn.goes_on_later')], counts: ['finds' => $found])
            : new TurnTold($run->state === StrategyResearchRun::FINISHED ? TurnTold::DONE : TurnTold::NOTHING, [Said::of('strategy_look.turn.looked_for', ['kind' => Said::of('strategy_look.kinds.'.$kind), 'count' => $found])],
                $run->reason === null ? [] : [Said::of('strategy_look.reasons.'.$run->reason)], ['finds' => $found]);
    }

    private static function dayNumber(CarbonImmutable $day): int
    {
        return (int) CarbonImmutable::parse('2027-01-04', 'UTC')->diffInDays(CarbonImmutable::parse($day->toDateString(), 'UTC'), absolute: true);
    }
}
