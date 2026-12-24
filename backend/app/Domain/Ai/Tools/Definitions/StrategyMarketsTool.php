<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyGround;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketLinks;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketGap;
use App\Models\User;

/** The markets one company is in or thinks of, what is missing there, and the plans to enter. */
final class StrategyMarketsTool extends StrategyTool
{
    private const OF_EACH = 14;

    public function __construct(StrategyGround $ground, InTurn $inTurn, CompanyKnowledge $knowledge, private readonly MarketBook $book)
    {
        parent::__construct($ground, $inTurn, $knowledge);
    }

    public function key(): string
    {
        return 'strategy_markets';
    }

    public function purpose(): string
    {
        return 'The markets of the company with its place in each (sells there, wants to, new), what buyers ask for and do not find, and the plans to enter a market. A suggested market was thought of by the application and nobody took it up yet.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $markets = self::seen($lines, static fn () => StrategyMarket::query()->whereIn('state', [StrategyMarket::FOLLOWED, StrategyMarket::SUGGESTED]));

        $lines->count('markets', (clone $markets)->count());

        foreach ($lines->first($markets->with('place')->orderByRaw("case state when 'followed' then 0 else 1 end")->orderBy('id'), self::OF_EACH) as $one) {
            $lines->add($this->book->nameOf($one), Said::of('strategy_markets.relations.'.$this->book->relation($who, $one)), $one->state === StrategyMarket::SUGGESTED ? Kinds::SUGGESTION : Kinds::RECORDED,
                Said::of('strategy_markets.states.'.$one->state), $one->looked_at?->toDateString(), MarketLinks::market((int) $one->id), ['market', (int) $one->id]);
        }

        $gaps = self::seen($lines, static fn () => StrategyMarketGap::query()->whereIn('state', [StrategyMarketGap::SUGGESTED, StrategyMarketGap::CONFIRMED]));

        foreach ($lines->first($gaps->orderByRaw("case state when 'confirmed' then 0 else 1 end")->orderByDesc('last_seen_on'), self::OF_EACH) as $one) {
            $lines->add(['en' => $one->subject, 'ar' => $one->subject_ar ?? $one->subject], Said::of('strategy_markets.gap_kinds.'.$one->kind), $one->state === StrategyMarketGap::SUGGESTED ? Kinds::SUGGESTION : Kinds::RECORDED,
                Said::of('strategy_markets.gap_states.'.$one->state), $one->last_seen_on?->toDateString(), MarketLinks::gap((int) $one->id), ['gap', (int) $one->id]);
        }

        $entries = self::seen($lines, static fn () => StrategyMarketEntry::query()->whereIn('state', [StrategyMarketEntry::DRAFT, StrategyMarketEntry::READY]));

        foreach ($lines->first($entries->orderByDesc('id'), self::OF_EACH) as $one) {
            $lines->name('named', 'entry:'.$one->id, $one->name);
            $lines->add($one->name, Said::of('strategy_cso.tools.market_entry'), Kinds::DRAFT, Said::of('strategy_markets.entry_states.'.$one->state), $one->decided_at?->toDateString(), MarketLinks::entry((int) $one->id), ['entry', (int) $one->id]);
        }
    }
}
