<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** Once a day: whatever still stands on a party that was joined with another goes over, because a try failed or because it was written by something that had begun before. */
final readonly class FollowsWhoWasLeft implements TakesATurn
{
    public function __construct(private JoinedParties $parties, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.parties.follow';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 3 && JoinedParties::whoWent((int) $company->id)->exists() ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        [$followed, $left] = $this->parties->takeAlong($this->knowledge->of($turn->company));

        return new TurnTold(
            match (true) {
                $left > 0 => TurnTold::PARTLY, $followed > 0 => TurnTold::DONE, default => TurnTold::NOTHING
            },
            $followed === 0 ? [] : [Said::of('strategy_core.joined.followed', ['count' => $followed])], $left === 0 ? [] : [Said::of('strategy_core.joined.left', ['count' => $left])], ['followed' => $followed, 'left' => $left],
        );
    }
}
