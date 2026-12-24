<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** A piece of work without a time of its own: it is due when something it rests on has changed, and only then. */
trait AfterAChange
{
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
        return null;
    }

    private static function told(Turn $turn, int $looked): TurnTold
    {
        return match (true) {
            ! $turn->hasTimeLeft() => new TurnTold(TurnTold::PARTLY, couldNot: [Said::of('strategy_cso.turn.left')], counts: ['looked' => $looked]),
            $looked === 0 => new TurnTold(TurnTold::NOTHING, counts: ['looked' => 0]),
            default => new TurnTold(TurnTold::DONE, [Said::of('strategy_cso.turn.looked_again')], counts: ['looked' => $looked]),
        };
    }
}
