<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the research of one company may take, in one version. What it says is never changed.
 *
 * @property array<string, array<string, int>> $limits unit => window => how much
 * @property list<string> $paid_sources
 */
final class ResearchBudget extends Model
{
    use LegalEntityScoped;

    public const WAITING = 'waiting';

    public const IN_FORCE = 'in_force';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const REPLACED = 'replaced';

    public const ENDED = 'ended';

    /** What follows once it is used up. A person set it. */
    public const PAUSE = 'pause';

    public const GO_ON_FREE = 'free';

    public const QUEUE = 'queue';

    public const ASK = 'ask';

    public const WHEN_USED_UP = [self::PAUSE, self::GO_ON_FREE, self::QUEUE, self::ASK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::WAITING, 'currency' => 'USD', 'paid_sources' => '[]', 'limits' => '{}', 'priority' => 5, 'when_used_up' => self::PAUSE];

    protected function casts(): array
    {
        return [
            'paid_sources' => 'array', 'limits' => 'array', 'rate_on' => 'immutable_date', 'until' => 'immutable_date',
            'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<StrategyWatchlist, $this> */
    public function watchlist(): BelongsTo
    {
        return $this->belongsTo(StrategyWatchlist::class, 'watchlist_id');
    }

    /** @return BelongsTo<User, $this> */
    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function isForAllOfIt(): bool
    {
        return $this->module === null && $this->watchlist_id === null && $this->provider === null;
    }

    /** The same everywhere the content is compared: what a yes was given to. */
    public function contentDigest(): string
    {
        $says = [];

        foreach (['legal_entity_id', 'module', 'watchlist_id', 'provider', 'version', 'currency', 'month_money', 'day_money', 'run_money', 'month_usd', 'day_usd', 'run_usd', 'max_age_seconds', 'priority', 'from_hour', 'until_hour', 'when_used_up', 'because'] as $one) {
            $says[$one] = $this->getAttribute($one) === null ? null : (string) $this->getAttribute($one);
        }

        $limits = $this->limits;
        ksort($limits);

        foreach ($limits as &$windows) {
            ksort($windows);
        }

        $sources = $this->paid_sources;
        sort($sources);

        return hash('sha256', json_encode([$says, $limits, $sources, $this->rate_on?->toDateString(), $this->until?->toDateString()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** What it allows in a month, or null where it allows no money. */
    public function allowedInAMonth(): ?Metric
    {
        return $this->month_usd === null ? null : Metric::ok(Money::of((string) $this->month_usd, 'USD'));
    }
}
