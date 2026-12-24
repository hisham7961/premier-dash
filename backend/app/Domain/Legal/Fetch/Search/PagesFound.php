<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

/** What came back from one search: the pages it returned and what the model says of them, or why there are none. */
final readonly class PagesFound
{
    /** No model is connected at all. */
    public const NO_MODEL = 'no_model_connected';

    /** None of those connected is recorded as one that can search the web. */
    public const NO_SEARCHER = 'no_model_that_searches';

    /** What one search costs is not recorded, so no spending limit could hold it. */
    public const NO_PRICE = 'no_price_for_a_search';

    /** The spending limit does not reach another answer. */
    public const AT_THE_LIMIT = 'at_the_limit';

    /** No spending limit stands over whoever would pay. */
    public const NO_SPENDING_LIMIT = 'no_spending_limit';

    /** All research on the web stands still, and somebody has to let it go on. */
    public const RESEARCH_STANDS_STILL = 'research_stands_still';

    /** It was asked and nothing came back. */
    public const NO_ANSWER = 'no_answer';

    /** It named pages and returned none, so what it named came out of its memory. */
    public const DID_NOT_SEARCH = 'it_did_not_search';

    /**
     * @param  list<array{address: string, title: ?string}>  $pages  what the search returned, from the provider's own fields
     * @param  list<array{what: string, name: string, name_ar: string, kind: string, address: string}>  $said  what the
     *                                                                                                         model wrote of a page, with the address it wrote
     */
    private function __construct(
        public ?string $why,
        public array $pages,
        public array $said,
        public ?string $model,
        public ?string $cost = null,
    ) {}

    /**
     * @param  list<array{address: string, title: ?string}>  $pages
     * @param  list<array{what: string, name: string, name_ar: string, kind: string, address: string}>  $said
     */
    public static function returned(array $pages, array $said, ?string $model, ?string $cost = null): self
    {
        return new self($pages === [] && $said !== [] ? self::DID_NOT_SEARCH : null, $pages, $said, $model, $cost);
    }

    public static function nothing(string $why, ?string $model = null): self
    {
        return new self($why, [], [], $model);
    }
}
