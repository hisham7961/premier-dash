<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Turns;

use App\Domain\Strategy\Center\AfterAChange;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;

/** Works out what our presence says from what was read already, after the profile has changed. */
final readonly class ThinksOfPresenceAgain implements TakesATurn
{
    use AfterAChange;

    public const NAME = 'strategy.presence.think';

    public function __construct(private PresenceAtWork $work, private CompanyKnowledge $knowledge) {}

    public function take(Turn $turn): TurnTold
    {
        return self::told($turn, $this->work->think($this->knowledge->of($turn->company), anew: true));
    }
}
