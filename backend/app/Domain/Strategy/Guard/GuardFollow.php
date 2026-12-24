<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use Carbon\CarbonImmutable;

/** The turn of each morning in which what was done is measured, what was forecast is checked, and what waits is told. */
final readonly class GuardFollow implements TakesATurn
{
    public const NAME = 'strategy.guard.follow';

    private const HOUR = 7;

    public function __construct(
        private CompanyKnowledge $knowledge,
        private EntityClock $clock,
        private FollowUp $follow,
        private ForecastBook $forecasts,
        private Learning $learning,
        private Telling $telling,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour < self::HOUR || ! StrategyGuardian::query()->where('legal_entity_id', $company->id)->exists() ? null : $now->format('Y-m-d');
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $today = $this->clock->today($turn->company)->startOfDay();
        $counts = ['measured' => $this->follow->measure($who, $today)];
        $woken = $this->follow->wake($who, $today);
        $counts += [
            'forecasts' => $turn->hasTimeLeft() ? $this->forecasts->check($who, $today) : 0,
            'woken' => count($woken), 'told' => $this->telling->news($who, $woken) + $this->follow->chase($who, $today),
            'suggested' => $this->learning->suggest($who),
        ];

        return array_filter($counts) === [] ? new TurnTold(TurnTold::NOTHING)
            : new TurnTold(TurnTold::DONE, [Said::of('strategy_guard.turn.followed')], [], $counts);
    }
}
