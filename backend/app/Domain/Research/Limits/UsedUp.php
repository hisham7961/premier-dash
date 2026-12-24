<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Models\ResearchBudget;
use Carbon\CarbonImmutable;

/** Why nothing more is given, and what a person said should follow. */
final readonly class UsedUp
{
    /** A limit has been reached. */
    public const LIMIT = 'limit_reached';

    public const PAUSED = 'research_is_paused';

    /** Work nobody is waiting for runs only in the hours that were set. */
    public const OUTSIDE_HOURS = 'outside_the_hours';

    /** No budget that a person approved allows for a paid source here. */
    public const NO_BUDGET = 'no_budget';

    /** There is a budget, and this source is not one of those it pays for. */
    public const SOURCE_NOT_PAID = 'source_not_allowed';

    /** A budget applies and nobody has written down what it costs. */
    public const NO_PRICE = 'no_price';

    /**
     * @param  string|null  $window  `run`, `day` or `month`, for a limit
     * @param  string  $then  one of `ResearchBudget::WHEN_USED_UP`
     * @param  CarbonImmutable|null  $again  when there is something left once more, where that comes by itself
     * @param  string|null  $source  the one paid source this is about, where everything else goes on
     */
    public function __construct(
        public string $unit,
        public string $code,
        public ?string $window = null,
        public ?int $budgetId = null,
        public string $then = ResearchBudget::PAUSE,
        public ?CarbonImmutable $again = null,
        public ?string $source = null,
    ) {}
}
