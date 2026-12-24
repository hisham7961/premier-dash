<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** What came of a search. Only `answered` without hits says that nothing was found. */
final readonly class SearchAnswer
{
    public const ANSWERED = 'answered';

    /** Nobody was asked: no provider is set up. */
    public const NO_PROVIDER = 'no_provider';

    public const FAILED = 'failed';

    public const PAUSED = 'paused';

    public const OVER_BUDGET = 'over_budget';

    /**
     * @param  list<SearchHit>  $hits
     * @param  string|null  $adapter  who answered
     * @param  string|null  $cost  a decimal in `currency`, or null where nobody said what it cost
     * @param  string|null  $reason  a code, with its words in `strategy_fetch`. Beside `answered` it says what was not searched
     * @param  list<array{adapter: string, state: string, reason: ?string, hits: int}>  $asked  each way that was asked, or why it was not
     * @param  list<array{what: string, name: string, name_ar: string, kind: string, address: string}>  $said  what a model wrote beside the pages of an official search. Only a claim, and never an address to read
     * @param  string|null  $by  the model that searched
     */
    public function __construct(
        public string $state,
        public array $hits = [],
        public ?string $adapter = null,
        public ?string $cost = null,
        public ?string $currency = null,
        public ?string $reason = null,
        public array $asked = [],
        public array $said = [],
        public ?string $by = null,
    ) {}
}
