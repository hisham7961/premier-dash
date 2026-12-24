<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyMarket;
use App\Models\User;
use Illuminate\Support\Str;

/** What the server does about markets by itself: it draws them from the profile, thinks of new ones and of gaps, and reads official numbers. */
final readonly class MarketsAtWork
{
    public function __construct(
        private MarketBook $book, private MarketIdeas $ideas, private GapFinder $gaps, private OfficialReading $official, private ResearchAllowances $allowances,
    ) {}

    /** @return array{drawn: int, suggested: int, gaps: int} */
    public function think(Knowledge $who, ?Turn $turn = null): array
    {
        $isOver = static fn (): bool => Turn::isOver($turn);

        return ['drawn' => $this->book->draw($who), 'suggested' => $isOver() ? 0 : $this->ideas->look($who), 'gaps' => $isOver() ? 0 : $this->gaps->look($who)];
    }

    /**
     * @param  StrategyMarket|null  $only  the one a person asked for, or null for every country that is followed
     * @return array{markets: int, not_read: int, numbers: int, new: int, why: string|null}
     */
    public function read(Knowledge $who, Turn|\DateTimeInterface $until, ?StrategyMarket $only = null, ?User $by = null): array
    {
        $told = ['markets' => 0, 'not_read' => 0, 'numbers' => 0, 'new' => 0, 'why' => null];
        $markets = $only !== null ? [$only] : StrategyMarket::query()->whateverItNeeds()->where('kind', StrategyMarket::COUNTRY)->where('state', StrategyMarket::FOLLOWED)
            ->orderByRaw('looked_at nulls first')->orderBy('id')->get()->all();

        if ($markets === []) {
            return $told;
        }

        $allowance = $this->allowances->open(Errand::for($who->company, ResearchModule::MARKETS, 'markets:'.Str::ulid(), null, $by));

        foreach ($markets as $market) {
            $one = $this->official->read($who, $market, $allowance, $until);
            $told['markets'] += $one['state'] === OfficialReading::NOT_READ ? 0 : 1;
            $told['not_read'] += in_array($one['state'], [OfficialReading::NOT_READ, OfficialReading::PARTLY], true) ? 1 : 0;
            $told['numbers'] += $one['numbers'];
            $told['new'] += $one['new'];
            $told['why'] ??= $one['why'];
        }

        return $told;
    }
}
