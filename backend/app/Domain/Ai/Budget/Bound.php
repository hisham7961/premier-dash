<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Models\AiSpend;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * A limit that stands on a piece of work, a run or the terms of an employee and has no row among the budgets. It is
 * held under the same lock and against the same ledger. Null is no limit.
 */
final readonly class Bound
{
    public const RUN = 'run';

    public const ORDER = 'order';

    public const EMPLOYEE = 'employee';

    /** @param  CarbonImmutable|null  $since  from when on it counts, or everything */
    public function __construct(
        public string $of,
        public int $id,
        public ?string $usd = null,
        public ?int $tokens = null,
        public ?int $calls = null,
        public ?CarbonImmutable $since = null,
    ) {
        if (! in_array($of, [self::RUN, self::ORDER, self::EMPLOYEE], true)) {
            throw new InvalidArgumentException("Nothing is bounded by '{$of}'.");
        }
    }

    /** @return Builder<AiSpend> what counts against it */
    public function rows(): Builder
    {
        $rows = AiSpend::query()->counted()->when($this->since !== null, fn (Builder $since): Builder => $since->where('reserved_at', '>=', $this->since?->utc()));

        return match ($this->of) {
            self::RUN => $rows->where('workforce_purse_id', $this->id),
            // Work under it counts as well: cut in pieces it costs the same limit.
            self::ORDER => $rows->whereRaw('workforce_orders @> ?::jsonb', [json_encode([$this->id])]),
            default => $rows->where('workforce_deployment_id', $this->id),
        };
    }
}
