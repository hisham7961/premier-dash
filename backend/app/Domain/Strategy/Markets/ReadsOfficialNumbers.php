<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyMarket;
use Carbon\CarbonImmutable;

/** Once a month the official numbers of every country that is followed, as long as somebody has turned that way on. */
final readonly class ReadsOfficialNumbers implements TakesATurn
{
    public function __construct(private MarketsAtWork $work, private OfficialReading $official, private CompanyKnowledge $knowledge) {}

    public function name(): string
    {
        return 'strategy.markets.official';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->hour >= 3 && $this->official->whyNot() === null
            && StrategyMarket::query()->whateverItNeeds()->where('kind', StrategyMarket::COUNTRY)->where('state', StrategyMarket::FOLLOWED)->exists() ? $now->format('Y-m') : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $told = $this->work->read($this->knowledge->of($turn->company), $turn->until);

        return new TurnTold(
            match (true) {
                $told['not_read'] > 0 => TurnTold::PARTLY,
                $told['new'] === 0 => TurnTold::NOTHING,
                default => TurnTold::DONE,
            },
            [Said::of('strategy_markets.turn.official', ['markets' => $told['markets'], 'numbers' => $told['new']])],
            $told['not_read'] === 0 ? [] : [Said::of('strategy_markets.turn.not_read', ['count' => $told['not_read']])],
            array_diff_key($told, ['why' => true]),
        );
    }
}
