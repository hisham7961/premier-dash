<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** After the pages were read: what matches ours, which kind of competitor each is, and what the series show. */
final readonly class ThinksOfRivalsDaily implements TakesATurn
{
    public function __construct(private RivalsAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.rivals.think';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 5 && RivalBook::followed()->exists() ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $told = $this->work->think($this->knowledge->of($turn->company), $turn->until);

        return new TurnTold(
            $told['is_over'] ? TurnTold::PARTLY : TurnTold::DONE, [Said::of('strategy_rivals.turn.thought', ['count' => $told['looked_at']])],
            $told['is_over'] ? [Said::of('strategy_rivals.turn.stopped')] : [], ['looked_at' => $told['looked_at'], 'outlooks' => $told['outlooks'], 'settled' => $told['settled']],
        );
    }
}
