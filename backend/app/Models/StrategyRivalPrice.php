<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** A price of a competitor as it stood on one day. The database refuses a change. */
class StrategyRivalPrice extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    /** A price nobody has seen for longer than this is one of the past. */
    public const FRESH_DAYS = 45;

    public const LIST = 'list';

    public const OFFER = 'offer';

    public const FROM = 'from';

    public const TO = 'to';

    public const KINDS = [self::LIST, self::OFFER, self::FROM, self::TO];

    public const TAXES = ['included', 'excluded', 'unknown'];

    public const SHIPPINGS = ['included', 'extra', 'unknown'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen_on' => 'immutable_date', 'valid_from' => 'immutable_date', 'valid_until' => 'immutable_date', 'doubts' => 'array'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(StrategyRivalItem::class, 'strategy_rival_item_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by')->withTrashed();
    }

    /**
     * What was seen of each item on the last day a price of it was seen in one place at one seller. Those of
     * one look belong together, so an offer older than the last list price there is over. What stands in one
     * country says nothing about another.
     *
     * @param  Builder<StrategyRivalPrice>  $prices
     */
    #[Scope]
    protected function ofTheLastDay(Builder $prices): void
    {
        $prices->where('strategy_rival_prices.seen_on', static fn (QueryBuilder $last): QueryBuilder => $last->from('strategy_rival_prices as later')->selectRaw('max(later.seen_on)')
            ->whereColumn('later.legal_entity_id', 'strategy_rival_prices.legal_entity_id')->whereColumn('later.strategy_rival_item_id', 'strategy_rival_prices.strategy_rival_item_id')
            ->whereRaw('later.place is not distinct from strategy_rival_prices.place and later.seller is not distinct from strategy_rival_prices.seller'));
    }

    /**
     * What holds on this day: it has begun, it is not over, and somebody saw it lately. The same as {@see holdsOn}.
     *
     * @param  Builder<StrategyRivalPrice>  $prices
     */
    #[Scope]
    protected function holdingOn(Builder $prices, string $day): void
    {
        $prices->where('seen_on', '>=', CarbonImmutable::parse($day)->subDays(self::FRESH_DAYS)->toDateString())
            ->where(static fn (Builder $from): Builder => $from->whereNull('valid_from')->orWhere('valid_from', '<=', $day))
            ->where(static fn (Builder $until): Builder => $until->whereNull('valid_until')->orWhere('valid_until', '>=', $day));
    }

    public function holdsOn(string $day): bool
    {
        return $this->whyNotOn($day) === [];
    }

    /** @return list<'not_seen_lately'|'not_yet'|'no_longer_holds'> what speaks against it on this day */
    public function whyNotOn(string $day): array
    {
        return array_keys(array_filter([
            'not_seen_lately' => $this->daysSince($day) > self::FRESH_DAYS,
            'not_yet' => $this->valid_from !== null && $this->valid_from->toDateString() > $day,
            'no_longer_holds' => $this->valid_until !== null && $this->valid_until->toDateString() < $day,
        ]));
    }

    public function daysSince(string $day): int
    {
        return (int) $this->seen_on->diffInDays(CarbonImmutable::parse($day), true);
    }
}
