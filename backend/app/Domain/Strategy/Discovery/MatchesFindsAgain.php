<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Strategy\Center\AfterAChange;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;

/** Lays what was found, and nobody has decided about, beside the profile as it is now. */
final readonly class MatchesFindsAgain implements TakesATurn
{
    use AfterAChange;

    public const NAME = 'strategy.look.match';

    public function __construct(private FindsDesk $finds, private CompanyKnowledge $knowledge) {}

    public function take(Turn $turn): TurnTold
    {
        return self::told($turn, $this->finds->matchAgain($this->knowledge->of($turn->company), $turn));
    }
}
