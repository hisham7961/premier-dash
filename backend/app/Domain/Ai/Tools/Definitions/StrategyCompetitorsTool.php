<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalLinks;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalOutlook;
use App\Models\User;

/** Who the competitors of one company are, what changed at them and what may come. */
final class StrategyCompetitorsTool extends StrategyTool
{
    private const OF_EACH = 14;

    public function key(): string
    {
        return 'strategy_competitors';
    }

    public function purpose(): string
    {
        return 'The competitors the company follows, what was seen to change at them (prices, products, campaigns), and what may come next. Something seen in public, a hypothesis and a forecast are told apart in "kind" and "state": keep them apart.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $rivals = self::seen($lines, static fn () => RivalBook::all()->where('state', StrategyParty::CONFIRMED));
        $lines->count('competitors', (clone $rivals)->count());

        $named = $lines->first($rivals->orderBy('name'), self::OF_EACH);
        $kinds = StrategyRival::query()->whereIn('strategy_party_id', $named->pluck('id'))->get()->mapWithKeys(static fn (StrategyRival $one): array => [(int) $one->strategy_party_id => $one->said_kind ?? $one->worked_kind]);

        foreach ($named as $party) {
            $lines->name('named', 'party:'.$party->id, $party->name);
            $lines->name('named', 'party:'.$party->id, $party->name_ar);
            $lines->add($party->name, Said::of('strategy_rivals.kinds.'.($kinds[$party->id] ?? 'open')), Kinds::RECORDED, link: RivalLinks::party((int) $party->id), record: ['competitor', (int) $party->id]);
        }

        $changes = self::seen($lines, static fn () => StrategyRivalChange::query()->where('is_news', true)->whereIn('weight', [StrategyRivalChange::MATERIAL, StrategyRivalChange::NOTABLE]));

        foreach ($lines->first($changes->with('party')->orderByDesc('seen_on')->orderByDesc('id'), self::OF_EACH) as $one) {
            $lines->name('named', 'party:'.$one->strategy_party_id, $one->party?->name);
            $lines->add($one->party?->name, $one->said, Kinds::SEEN, Said::of('strategy_rivals.weights.'.$one->weight), $one->seen_on->toDateString(), RivalLinks::change((int) $one->id), ['change', (int) $one->id]);
        }

        $ahead = self::seen($lines, static fn () => StrategyRivalOutlook::query()->where('state', StrategyRivalOutlook::CURRENT)->whereIn('kind', [StrategyRivalOutlook::HYPOTHESIS, StrategyRivalOutlook::FORECAST, StrategyRivalOutlook::TO_WATCH]));

        foreach ($lines->first($ahead->with('party')->orderByDesc('worked_on')->orderByDesc('id'), self::OF_EACH) as $one) {
            $lines->add($one->party?->name, $one->said, $one->kind === StrategyRivalOutlook::FORECAST ? Kinds::FORECAST : Kinds::SUGGESTION, Said::of('strategy_rivals.natures.'.$one->kind), $one->worked_on->toDateString(), RivalLinks::party((int) $one->strategy_party_id));
        }
    }
}
