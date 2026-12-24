<?php

declare(strict_types=1);

namespace App\Domain\Research;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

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
     * @param  string|null  $reason  a code, with its words in `strategy_fetch`
     * @param  Model|null  $page  a row of `research_pages`
     * @param  Model|null  $version  a row of `research_page_versions`, and so is the one before it
     * @param  CarbonImmutable  $at  the day the version was last seen like this, or of the attempt
     */
    public function __construct(
        public string $state,
        public ?string $reason,
        public ?Model $page,
        public ?Model $version,
        public ?Model $previous,
        public CarbonImmutable $at,
    ) {}

    public function hasAPage(): bool
    {
        return $this->version !== null;
    }
}
