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

/** Early each day on the clock of the company, the pages of its competitors that nobody has tried since the day before. */
final readonly class ReadsRivalsDaily implements TakesATurn
{
    public function __construct(private RivalsAtWork $work, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.rivals.read';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 4 && RivalBook::followed()->exists() ? $now->toDateString() : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $told = $this->work->read($this->knowledge->of($turn->company), $turn->until);
        $counts = ['looked_at' => $told['looked_at'], 'pages' => $told['pages'], 'not_read' => $told['not_read'], 'changes' => $told['changes']];
        $could = array_values(array_filter([
            $told['not_read'] > 0 ? Said::of('strategy_rivals.turn.not_read', ['count' => $told['not_read']]) : null,
            $told['is_over'] ? Said::of('strategy_rivals.turn.stopped') : null,
        ]));

        return new TurnTold(match (true) {
            $told['is_over'] => TurnTold::PARTLY,
            $told['pages'] === 0 => TurnTold::NOTHING,
            default => TurnTold::DONE,
        }, [Said::of('strategy_rivals.turn.read', ['pages' => $told['pages'], 'count' => $told['looked_at']])], $could, $counts);
    }
}
