<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Models\ResearchPage;
use App\Models\ResearchPageVersion;
use Carbon\CarbonImmutable;

/**
 * What came of asking for one page.
 *
 * Only `read` and `unchanged` have a version. Every other state says why there is none, and none of them
 * says that nothing is there: `previous` is then what the page said when it was last read.
 */
final readonly class PageRead
{
    public const READ = 'read';

    public const UNCHANGED = 'unchanged';

    public const REFUSED = 'refused';

    public const BLOCKED = 'blocked';

    public const NEEDS_A_BROWSER = 'needs_a_browser';

    public const GONE = 'gone';

    public const FAILED = 'failed';

    public const PAUSED = 'paused';

    public const OVER_BUDGET = 'over_budget';

    /**
     * @param  string|null  $reason  one of {@see Why}, or the unit an {@see Allowance} ran out of; the words are in `strategy_fetch`
     * @param  CarbonImmutable  $at  the day the version was last seen like this, or of the attempt
     */
    public function __construct(
        public string $state,
        public ?string $reason,
        public ?ResearchPage $page,
        public ?ResearchPageVersion $version,
        public ?ResearchPageVersion $previous,
        public CarbonImmutable $at,
    ) {}

    public function hasAPage(): bool
    {
        return $this->version !== null;
    }
}
