<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Looks again at whatever is due, what matters most first, for as long as a turn lasts. */
final readonly class WatchesByItself implements TakesATurn
{
    private const MOST = 120;

    public function __construct(private WatchVisits $visits, private CompanyKnowledge $knowledge, private EntityClock $clock) {}

    public function name(): string
    {
        return 'strategy.look.watch';
    }

    public function queue(): string
    {
        return 'research';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $this->due($company, $now)->exists() ? $now->format('Y-m-d\TH:').($now->minute < 30 ? '00' : '30') : null;
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $came = ['changed' => 0, 'same' => 0, 'first' => 0, 'no_answer' => 0, 'held' => 0];
        $left = 0;

        foreach ($this->due($turn->company, CarbonImmutable::now())->with('watchlist')->limit(self::MOST)->get() as $item) {
            // Once nothing more is given, asking for the rest would only write the same reason on every one.
            if (! $turn->hasTimeLeft() || $came['held'] >= 3) {
                $left++;

                continue;
            }

            if ($item->state === StrategyWatchItem::SNOOZED) {
                $item->update(['state' => StrategyWatchItem::WATCHED, 'snoozed_until' => null]);
            }

            $came[$this->visits->visit($item, $who)]++;
        }

        $seen = $came['changed'] + $came['same'] + $came['first'];

        return new TurnTold(match (true) {
            $left > 0 || $came['held'] > 0 => TurnTold::PARTLY,
            $seen + $came['no_answer'] > 0 => TurnTold::DONE,
            default => TurnTold::NOTHING,
        }, $seen === 0 ? [] : [Said::of('strategy_look.turn.looked_at', ['count' => $seen, 'changed' => $came['changed']])], array_values(array_filter([
            $came['no_answer'] === 0 ? null : Said::of('strategy_look.turn.no_answer', ['count' => $came['no_answer']]),
            $came['held'] === 0 ? null : Said::of('strategy_look.turn.held'),
        ])), [...$came, 'left' => $left]);
    }

    /** @return Builder<StrategyWatchItem> */
    private function due(LegalEntity $company, CarbonImmutable $now): Builder
    {
        $today = $this->clock->today($company)->toDateString();

        return StrategyWatchItem::query()->whateverItNeeds()->where('strategy_watch_items.legal_entity_id', $company->id)->where('next_at', '<=', $now->utc())
            ->join('strategy_watchlists as lists', 'lists.id', '=', 'strategy_watch_items.strategy_watchlist_id')->where('lists.state', StrategyWatchlist::WATCHED)
            ->where(static fn (Builder $any): Builder => $any->where('strategy_watch_items.state', StrategyWatchItem::WATCHED)
                ->orWhere(static fn (Builder $one): Builder => $one->where('strategy_watch_items.state', StrategyWatchItem::SNOOZED)->where('strategy_watch_items.snoozed_until', '<=', $today))
                ->orWhere(static fn (Builder $one): Builder => $one->where('strategy_watch_items.state', StrategyWatchItem::SUGGESTED)->where('lists.follows_suggestions', true)))
            ->orderByRaw("array_position(array['high', 'normal', 'low'], coalesce(strategy_watch_items.priority, lists.priority)::text), next_at, strategy_watch_items.id")
            ->select('strategy_watch_items.*');
    }
}
